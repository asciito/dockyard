<?php

use App\Dockyard\Compose\ComposeInspector;
use App\Dockyard\Compose\ComposeTemplate;
use App\Dockyard\Detection\ProjectDetector;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Stubs;
use Illuminate\Support\Arr;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->images = [
        'php' => ['8.4' => 'php-default:1.0.0', '8.2' => 'php-82:1.0.0'],
        'wordpress' => 'wp:1.0.0',
        'node' => sentinelNodeImages(['22', '24', '26']),
    ];
    $this->stubs = new Stubs(new Paths('/no-dockyard-home'), dirname(__DIR__, 4).'/stubs');
    $this->templates = new ComposeTemplate($this->stubs, $this->images, ['13' => '24', '12' => '22', '10' => '18']);
    $this->inspector = new ComposeInspector('dockyard');
});

/**
 * The sentinel Node images of $series. Built at run time because PHP turns a
 * numeric series written as a literal key into an integer, which the type of
 * the table does not allow.
 *
 * @param  list<string>  $series
 * @return array<string, string>
 */
function sentinelNodeImages(array $series): array
{
    return array_combine(array_map(strval(...), $series), array_map(fn (string $s) => "node-{$s}:1.0.0", $series));
}

/**
 * The image of a language in the test's own table: the one of $series, or the
 * default (the first) when no series is given. WordPress has a single image.
 *
 * @param  array<string, string>|string  $images
 */
function pinnedImage(array|string $images, ?string $series = null): string
{
    return is_string($images) ? $images : ($series === null ? reset($images) : $images[$series]);
}

test('every image the app ships is pinned to an exact version', function () {
    $images = Arr::flatten((require dirname(__DIR__, 4).'/config/dockyard.php')['compose_images']);

    expect($images)->not->toBeEmpty()->each->toMatch('/:v?\d+\.\d+\.\d+/');
});

test('the draft of each stack is valid yaml that dockyard can route', function (array $files, string $service, int $port) {
    $path = $this->projectFolder('shop', $files);
    $stack = (new ProjectDetector)->detect($path);
    $draft = $this->templates->render($stack, $path);
    $file = $this->projectFolder('composes', ['shop.yml' => $draft]).'/shop.yml';

    $this->inspector->inspectValidContents($path, $file, $draft);
    $report = $this->inspector->inspect($path, $stack->defaultPort, $file);

    expect($report->errors)->toBe([]);
    expect([$report->suggestedService, $report->suggestedPort])->toBe([$service, $port]);
})->with([
    'laravel with vite' => [['composer.json' => '{"require":{"laravel/framework":"^12"}}', 'package.json' => '{}', 'vite.config.js' => ''], 'app', 8080],
    'laravel without vite' => [['composer.json' => '{"require":{"laravel/framework":"^12"}}', 'public/index.php' => '<?php'], 'app', 8080],
    'wordpress' => [['wp-config.php' => '<?php'], 'app', 80],
    'vite' => [['package.json' => '{"devDependencies":{"vite":"^6"}}'], 'app', 5173],
]);

test('a folder dockyard has no draft for is refused', function (array $files) {
    $path = $this->projectFolder('shop', $files);
    $stack = (new ProjectDetector)->detect($path);

    expect($this->templates->supports($stack))->toBeFalse();
    expect(fn () => $this->templates->render($stack, $path))
        ->toThrow(DockyardException::class, 'Dockyard only generates one for Laravel, WordPress and Vite projects');
})->with([
    'a static site' => [['index.html' => '<h1>Shop</h1>']],
    'php without laravel' => [['index.php' => '<?php echo 1;']],
    'node without vite' => [['package.json' => '{"dependencies":{"express":"^4"}}']],
]);

// pnpm and Yarn 2 or later hand a `--` over to Vite, which then ignores what follows it.
test('vite listens on every interface of the container', function (array $lockfile, string $command) {
    $path = $this->projectFolder('shop', ['package.json' => '{"devDependencies":{"vite":"^6"}}', ...$lockfile]);

    $compose = Yaml::parse($this->templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['services']['app']['command'])->toBe("sh -c \"{$command} --host 0.0.0.0 --port 5173\"");
})->with([
    'npm' => [[], 'npm install && npm run dev --'],
    'pnpm' => [['pnpm-lock.yaml' => ''], 'corepack enable && pnpm install && pnpm run dev'],
    'yarn' => [['yarn.lock' => ''], 'corepack enable && yarn install && yarn dev'],
]);

test('every draft runs the image its table gives the stack, pinned to an exact version', function (array $files, string $language, ?string $series) {
    $path = $this->projectFolder('shop', $files);

    $draft = $this->templates->render((new ProjectDetector)->detect($path), $path);

    expect($draft)->toContain('image: '.pinnedImage($this->images[$language], $series));
    preg_match_all('/(?:image:|FROM) (\S+)/', $draft, $images);
    expect($images[1])->not->toBeEmpty()->each->toMatch('/:v?\d+\.\d+\.\d+/');
})->with([
    'laravel with vite' => [['composer.json' => '{"require":{"laravel/framework":"^12"}}', 'vite.config.js' => ''], 'node', '22'],
    'wordpress' => [['wp-config.php' => '<?php'], 'wordpress', null],
    'vite' => [['package.json' => '{"devDependencies":{"vite":"^6"}}'], 'node', '22'],
]);

test('php projects get the image of their php version', function (string $php, ?string $series) {
    $path = $this->projectFolder('shop', ['composer.json' => json_encode(['require' => ['php' => $php, 'laravel/framework' => '^12']])]);

    $draft = $this->templates->render((new ProjectDetector)->detect($path), $path);

    expect($draft)->toContain('FROM '.pinnedImage($this->images['php'], $series)."-alpine\n");
})->with([
    'a listed version' => ['^8.2', '8.2'],
    'a version with no image' => ['^8.0', null],
    'a series that lost support' => ['^8.1', null],
    'no version' => ['*', null],
]);

test('vite is detected by its config file in any of its extensions', function (string $config) {
    $path = $this->projectFolder('shop', [$config => '']);

    expect($this->templates->usesVite($path))->toBeTrue();
})->with(['vite.config.js', 'vite.config.ts', 'vite.config.mjs', 'vite.config.mts', 'vite.config.cjs', 'vite.config.cts']);

test('a project without a vite config does not use vite', function () {
    expect($this->templates->usesVite($this->projectFolder('shop', ['package.json' => '{}'])))->toBeFalse();
});

test('vite gets the node image of the version its project asks for', function (array $files, string $series) {
    $path = $this->projectFolder('shop', $files);

    $draft = $this->templates->render((new ProjectDetector)->detect($path), $path);

    expect($draft)->toContain('image: '.$this->images['node'][$series]);
})->with([
    'from .nvmrc' => [['package.json' => '{"devDependencies":{"vite":"^6"}}', '.nvmrc' => "v24.1.0\n"], '24'],
    'from engines' => [['package.json' => '{"devDependencies":{"vite":"^6"},"engines":{"node":">=26"}}'], '26'],
    'a series that lost support' => [['package.json' => '{"devDependencies":{"vite":"^6"},"engines":{"node":"^20"}}'], '22'],
]);

/**
 * A Laravel folder with Vite, on $laravel when given (from composer.lock).
 *
 * @param  array<string, string>  $files
 * @return array<string, string>
 */
function laravelWithVite(?string $laravel, array $files = []): array
{
    return [
        'composer.json' => '{"require":{"php":"^8.4","laravel/framework":"*"}}',
        ...($laravel === null ? [] : ['composer.lock' => json_encode(['packages' => [['name' => 'laravel/framework', 'version' => "v{$laravel}"]]])]),
        'vite.config.js' => '',
        ...$files,
    ];
}

test('the vite service of a laravel project gets the node of the version of laravel it is on', function (?string $laravel, string $series) {
    $path = $this->projectFolder('shop', laravelWithVite($laravel));

    $compose = Yaml::parse($this->templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['services']['vite']['image'])->toBe($this->images['node'][$series])
        ->and($compose['services']['app']['build']['dockerfile_inline'])->toContain('FROM '.pinnedImage($this->images['php']).'-alpine');
})->with([
    'laravel 13' => ['13.44.1', '24'],
    'laravel 12' => ['12.4.1', '22'],
    'laravel 10, whose node is no longer listed' => ['10.48.0', '22'],
    'a laravel newer than the table' => ['14.0.0', '24'],
    'no version of laravel' => [null, '22'],
]);

test('the node a laravel project asks for wins over its version of laravel', function (array $files, string $series) {
    $path = $this->projectFolder('shop', laravelWithVite('13.44.1', $files));

    $compose = Yaml::parse($this->templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['services']['vite']['image'])->toBe($this->images['node'][$series]);
})->with([
    'from .nvmrc' => [['.nvmrc' => "26\n"], '26'],
    'from engines' => [['package.json' => '{"engines":{"node":">=22"}}'], '22'],
]);

test('node_modules lives in a named volume', function (array $files, string $service, string $target) {
    $path = $this->projectFolder('shop', $files);

    $compose = Yaml::parse($this->templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['services'][$service]['volumes'])->toContain("node_modules:{$target}")
        ->and($compose['volumes'])->toHaveKey('node_modules');
})->with([
    'vite' => [['package.json' => '{"devDependencies":{"vite":"^6"}}'], 'app', '/app/node_modules'],
    'laravel vite' => [['composer.json' => '{"require":{"laravel/framework":"^12"}}', 'vite.config.js' => ''], 'vite', '/var/www/html/node_modules'],
]);

test('a laravel project gets a queue worker and a scheduler on the image of the app', function (array $files) {
    $path = $this->projectFolder('shop', ['composer.json' => '{"require":{"laravel/framework":"^12"}}', ...$files]);

    $compose = Yaml::parse($this->templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['services']['queue']['command'])->toBe('php artisan queue:listen')
        ->and($compose['services']['scheduler']['command'])->toBe('php artisan schedule:work');

    foreach (['queue', 'scheduler'] as $service) {
        expect($compose['services'][$service]['build'])->toBe($compose['services']['app']['build'])
            ->and($compose['services'][$service]['volumes'])->toBe(['.:/var/www/html'])
            ->and($compose['services'][$service]['healthcheck'])->toBe(['disable' => true])
            ->and($compose['services'][$service])->not->toHaveKey('labels');
    }
})->with([
    'with vite' => [['vite.config.js' => '']],
    'without vite' => [[]],
]);

test('the queue worker and the scheduler join the shared network, where the add-ons are', function () {
    $path = $this->projectFolder('shop', ['composer.json' => '{"require":{"laravel/framework":"^12"}}']);
    $templates = new ComposeTemplate($this->stubs, $this->images, network: 'shared-net');

    $compose = Yaml::parse($templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['networks'])->toBe(['dockyard' => ['name' => 'shared-net', 'external' => true]])
        ->and($compose['services']['queue']['networks'])->toBe(['default', 'dockyard'])
        ->and($compose['services']['scheduler']['networks'])->toBe(['default', 'dockyard']);
});

test('every draft declares the shared network, so a service can join it', function (array $files) {
    $path = $this->projectFolder('shop', $files);
    $templates = new ComposeTemplate($this->stubs, $this->images, network: 'shared-net');

    $compose = Yaml::parse($templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['networks'])->toBe(['dockyard' => ['name' => 'shared-net', 'external' => true]]);
})->with([
    'wordpress' => [['wp-config.php' => '<?php']],
    'vite' => [['package.json' => '{"devDependencies":{"vite":"^6"}}']],
]);

test('a laravel project with horizon runs it as its queue worker', function () {
    $path = $this->projectFolder('shop', ['composer.json' => '{"require":{"laravel/framework":"^12","laravel/horizon":"^5"}}']);

    $compose = Yaml::parse($this->templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['services']['queue']['command'])->toBe('php artisan horizon');
});

test('only laravel gets a queue worker and a scheduler', function (array $files) {
    $path = $this->projectFolder('shop', $files);

    $compose = Yaml::parse($this->templates->render((new ProjectDetector)->detect($path), $path));

    expect($compose['services'])->not->toHaveKeys(['queue', 'scheduler']);
})->with([
    'wordpress' => [['wp-config.php' => '<?php']],
    'vite' => [['package.json' => '{"devDependencies":{"vite":"^6"}}']],
]);
