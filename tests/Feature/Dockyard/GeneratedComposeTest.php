<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\InvalidComposeException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Stubs;
use App\Dockyard\Support\Warnings;
use App\Models\Project;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->fakeDocker();
});

const LARAVEL_COMPOSER = '{"require":{"laravel/framework":"^12.0"}}';

/**
 * Save $yaml as the generated compose of a project and register the project
 * again with the upstream its labels pick, as the Compose tab does.
 */
function saveGeneratedCompose(string $slug, string $yaml): Project
{
    $dockyard = app(Dockyard::class);
    $upstream = $dockyard->writeCompose($slug, $yaml);

    return $dockyard->link($dockyard->project($slug)->path, upstreamService: $upstream['service'], upstreamPort: $upstream['port']);
}

test('a folder without compose cannot be linked as it is', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);

    expect(fn () => app(Dockyard::class)->link($path))->toThrow(InvalidComposeException::class);

    expect(app(Dockyard::class)->project('landing'))->toBeNull();
});

test('a folder without compose is linked with a generated one kept outside the folder', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);

    $project = $dockyard->link($path, compose: $dockyard->draftCompose($path, 'landing'));

    expect($dockyard->composeFile($project))->toBe(app(Paths::class)->generatedCompose('landing'));
    expect($dockyard->isGenerated($project))->toBeTrue();
    expect([$project->webService->name, $project->webService->port])->toBe(['app', 5173]);
    expect(array_values(array_diff(scandir($path), ['.', '..'])))->toBe(['package.json']);
});

test('saving a generated compose updates the upstream port', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $draft = $dockyard->draftCompose($path, 'landing');
    $dockyard->link($path, compose: $draft);

    saveGeneratedCompose('landing', str_replace('dockyard.port: "5173"', 'dockyard.port: "4000"', $draft));

    expect($dockyard->project('landing')->webService->port)->toBe(4000);
});

test('a generated compose that is rejected is not kept', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);

    expect(fn () => $dockyard->link($path, upstreamService: 'missing', compose: $dockyard->draftCompose($path, 'landing')))
        ->toThrow(DockyardException::class, 'no service named [missing]');

    expect(app(Paths::class)->generatedCompose('landing'))->not->toBeFile();
});

test('relinking with a rejected compose keeps the one the project had', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $draft = $dockyard->draftCompose($path, 'landing');
    $dockyard->link($path, compose: $draft);
    $kept = file_get_contents(app(Paths::class)->generatedCompose('landing'));

    expect(fn () => $dockyard->link($path, compose: str_replace('dockyard.port: "5173"', 'dockyard.port: "99999"', $draft)))
        ->toThrow(InvalidComposeException::class);

    expect(file_get_contents(app(Paths::class)->generatedCompose('landing')))->toBe($kept);
});

test('saving a rejected compose keeps the one the project had', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $draft = $dockyard->draftCompose($path, 'landing');
    $dockyard->link($path, compose: $draft);
    $kept = file_get_contents(app(Paths::class)->generatedCompose('landing'));

    expect(fn () => saveGeneratedCompose('landing', str_replace('dockyard.port: "5173"', 'dockyard.port: "99999"', $draft)))
        ->toThrow(InvalidComposeException::class);

    expect(file_get_contents(app(Paths::class)->generatedCompose('landing')))->toBe($kept);
});

test('a laravel project without vite gets an app image with the usual extensions and no dev server', function () {
    $path = $this->projectFolder('Plain', ['composer.json' => LARAVEL_COMPOSER]);

    $draft = app(Dockyard::class)->draftCompose($path, 'plain');

    expect($draft)->not->toContain('vite:');
    expect(Yaml::parse($draft)['services']['app']['build']['dockerfile_inline'])->toBe('FROM '.array_values(config('dockyard.compose_images.php'))[0]."-alpine\nUSER root\nRUN apk add --no-cache bash\nRUN install-php-extensions intl gd imagick\nUSER www-data\n");
});

test('a draft stub edited while it built on debian keeps that image, which its apt lines need', function () {
    app(Stubs::class)->publish();
    file_put_contents(app(Paths::class)->stub('compose/php.stub'), "services:\n  app:\n    build:\n      dockerfile_inline: |\n        FROM {{ php_image }}\n        RUN apt-get install -y ffmpeg\n");

    $draft = app(Dockyard::class)->draftCompose($this->projectFolder('Plain', ['composer.json' => LARAVEL_COMPOSER]), 'plain');

    expect(Yaml::parse($draft)['services']['app']['build']['dockerfile_inline'])
        ->toBe('FROM '.array_values(config('dockyard.compose_images.php'))[0]."\nRUN apt-get install -y ffmpeg\n")
        ->not->toContain('alpine');
});

test('a laravel project with vite gets a dev server away from the port other vite servers take', function () {
    $path = $this->projectFolder('Shop', ['composer.json' => LARAVEL_COMPOSER, 'package.json' => '{}', 'vite.config.ts' => '']);

    $draft = app(Dockyard::class)->draftCompose($path, 'shop');

    expect($draft)->toContain('VITE_PORT: "15173"');
    expect($draft)->toContain('- "127.0.0.1:15173:15173"');
    expect($draft)->toContain('LARAVEL_SAIL: "1"');
});

test('a laravel project with vite gets a dev server on the first free port', function () {
    $this->host->shouldReceive('portInUse')->andReturnUsing(fn (int $port) => $port === 15174);
    app(Paths::class)->ensure();
    file_put_contents(app(Paths::class)->generatedCompose('other'), "ports:\n  - \"127.0.0.1:15173:15173\"\n");
    $path = $this->projectFolder('Shop', ['composer.json' => LARAVEL_COMPOSER, 'package.json' => '{}', 'vite.config.ts' => '']);

    $draft = app(Dockyard::class)->draftCompose($path, 'shop');

    expect($draft)->toContain('VITE_PORT: "15175"');
    expect($draft)->toContain('- "127.0.0.1:15175:15175"');
});

test('a laravel project with vite gets no dev server port past the last one', function () {
    $this->host->shouldReceive('portInUse')->andReturnUsing(fn (int $port) => $port <= 65535);
    $path = $this->projectFolder('Shop', ['composer.json' => LARAVEL_COMPOSER, 'package.json' => '{}', 'vite.config.ts' => '']);

    app(Dockyard::class)->draftCompose($path, 'shop');
})->throws(DockyardException::class, 'Every port from 15173 to 65535 is taken, so Dockyard cannot suggest one. Choose another port.');

test('the vite dev server uses the package manager of the lockfile', function () {
    $path = $this->projectFolder('Shop', ['composer.json' => LARAVEL_COMPOSER, 'package.json' => '{}', 'pnpm-lock.yaml' => '', 'vite.config.ts' => '']);

    $draft = app(Dockyard::class)->draftCompose($path, 'shop');

    expect($draft)->toContain('command: "sh -c \"corepack enable && pnpm install && exec pnpm run dev\""');
});

test('a laravel project with vite is routed to the app service', function () {
    $path = $this->projectFolder('Shop', ['composer.json' => LARAVEL_COMPOSER, 'package.json' => '{}', 'vite.config.ts' => '']);
    $dockyard = app(Dockyard::class);

    $project = $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);

    expect([$project->webService->name, $project->webService->port])->toBe(['app', 8080]);
});

test('a generated project takes a free compose project name and is still routed by its own name', function () {
    $this->fakeDocker(results: [
        // Volumes left by an earlier, unrelated project named "docs".
        "*'volume' 'ls' '--quiet' '--filter' 'label=com.docker.compose.project=docs'*" => Process::result("docs_data\n"),
    ]);

    $project = $this->linkedWithGeneratedCompose('docs');

    expect($project->composeProjectName())->toBe('docs-1');
    expect(file_get_contents(app(Paths::class)->site('docs')))->toContain('reverse_proxy docs:5173');
    expect(file_get_contents(app(Paths::class)->override('docs')))->toContain('- docs');
});

test('a generated project never takes the compose project of containers that exist', function (string $name) {
    $this->fakeDocker([$name => ['web' => 'exited']]);

    expect($this->linkedWithGeneratedCompose($name)->composeProjectName())->toBe("{$name}-1");
})->with(['a word' => 'docs', 'a number, which PHP turns into an integer as an array key' => '2024']);

test('a generated project linked while docker is down takes its slug and warns that it could not check it', function () {
    $this->fakeDocker(results: ["*'ps' '-a'*" => Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1)]);

    $project = $this->linkedWithGeneratedCompose('docs');

    expect($project->composeProjectName())->toBe('docs');
    expect(inEnglish(app(Warnings::class)->pull()))->toContain('Docker did not answer, so Dockyard could not check that no old containers or volumes use the name [docs]. If some do, the project will start with them.');
});

test('saving a generated compose keeps its compose project', function () {
    $this->fakeDocker(results: ["*'volume' 'ls' '--quiet' '--filter' 'label=com.docker.compose.project=docs'*" => Process::result("docs_data\n")]);
    $dockyard = app(Dockyard::class);
    $project = $this->linkedWithGeneratedCompose('docs');

    $saved = saveGeneratedCompose('docs', file_get_contents($dockyard->composeFile($project)));

    expect($saved->composeProjectName())->toBe('docs-1');
});

test('saving a generated compose after changing the name keeps the domain', function () {
    $path = $this->projectFolder('Landing', ['package.json' => '{"dependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $draft = $dockyard->draftCompose($path, 'landing');
    $dockyard->link($path, compose: $draft, https: false);
    $dockyard->update('landing', ['name' => 'Página de inicio']);

    $saved = saveGeneratedCompose('landing', $draft);

    expect([$saved->slug, $saved->name])->toBe(['landing', 'Página de inicio']);
    expect($dockyard->projects()->keys()->all())->toBe(['landing']);
    expect(app(Paths::class)->generatedCompose('landing'))->toBeFile();
});

test('renaming a generated project moves its compose and keeps its compose project', function () {
    $path = $this->projectFolder('docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    $dockyard = app(Dockyard::class);
    $dockyard->link($path, compose: $draft = $dockyard->draftCompose($path, 'docs'), https: false);

    $project = $dockyard->rename('docs', 'Manual');

    expect($project->composeProjectName())->toBe('docs');
    expect(file_get_contents(app(Paths::class)->generatedCompose('manual')))->toBe($draft);
    expect(app(Paths::class)->generatedCompose('docs'))->not->toBeFile();
    expect(file_get_contents(app(Paths::class)->site('manual')))->toContain('reverse_proxy manual:5173');
});

test('unlinking a generated project removes its containers, volumes, built image, compose and override', function () {
    $this->fakeDocker(results: ["*'volume' 'ls' '--quiet' '--filter' 'label=com.docker.compose.project=docs'*" => Process::result("docs_data\n")]);
    $this->linkedWithGeneratedCompose('docs');

    app(Dockyard::class)->unlink('docs');

    $this->assertComposeRan('docs-1', ['down', '--remove-orphans', '--timeout', '5', '--volumes', '--rmi', 'local'], files: []);
    expect(app(Paths::class)->generatedCompose('docs'))->not->toBeFile();
    expect(app(Paths::class)->override('docs'))->not->toBeFile();
});

test('a draft comes from the stub the user edited, and a saved one never changes with it', function () {
    app(Stubs::class)->publish();
    $paths = app(Paths::class);
    $stub = $paths->stub('compose/vite.stub');
    file_put_contents($stub, str_replace('image: {{ image }}', 'image: node:mine', file_get_contents($stub)));

    $this->linkedWithGeneratedCompose('docs');
    $saved = file_get_contents($paths->generatedCompose('docs'));
    file_put_contents($stub, 'services: broken');
    app(Dockyard::class)->sync();
    app(Dockyard::class)->start('docs');

    expect($saved)->toContain('image: node:mine')
        ->and(file_get_contents($paths->generatedCompose('docs')))->toBe($saved);
});

test('the node service of a generated compose runs as the user of this Mac, also from the reading that is kept', function () {
    installDockerCli($this->dockerBinary);
    $this->fakeDocker(results: ["*'config' '--format' 'json'*" => Process::result((string) json_encode([
        'services' => ['app' => [
            'image' => 'node:22.23.5-alpine',
            'command' => ['sh', '-c', 'npm install && npm run dev -- --host 0.0.0.0 --port 5173'],
            'entrypoint' => null,
            'expose' => ['5173'],
            'networks' => ['default' => null],
            'volumes' => [['type' => 'volume', 'source' => 'node_modules', 'target' => '/app/node_modules']],
        ]],
        'volumes' => ['node_modules' => ['name' => 'front_node_modules']],
    ]))]);
    $this->linkedWithGeneratedCompose('front');
    $file = app(Paths::class)->override('front');
    $ids = posix_getuid().':'.posix_getgid();

    $written = Yaml::parseFile($file)['services'];
    unlink($file);
    app(Dockyard::class)->update('front', ['upstream_port' => 4000]);

    expect($written['app']['user'])->toBe($ids)
        ->and($written['dockyard-node-modules']['command'])->toBe(['chown', '-R', $ids, '/node_modules'])
        ->and(Yaml::parseFile($file)['services'])->toBe($written);
    Process::assertRanTimes(fn (PendingProcess $process) => in_array('config', (array) $process->command, true), 1);
});

test('the node service keeps its user when the custom override changes its command', function () {
    $this->linkedWithGeneratedCompose('front');
    file_put_contents(app(Dockyard::class)->editableOverride('front'), "services:\n  app:\n    command: sh -c \"apk add git && npm run dev\"\n");

    app(Dockyard::class)->update('front', ['upstream_port' => 4000]);

    expect(Yaml::parseFile(app(Paths::class)->override('front'), Yaml::PARSE_CUSTOM_TAGS)['services'])
        ->not->toHaveKey('dockyard-node-modules')
        ->and(file_get_contents(app(Paths::class)->override('front')))->not->toContain('user:');
});

test('a compose file of the user keeps the user its node service runs as', function () {
    $this->linked('shop', "services:\n  web:\n    image: node:24\n    command: sh -c \"npm install && exec npm run dev\"\n    ports: ['8080:80']\n    volumes: ['.:/app', 'node_modules:/app/node_modules']\nvolumes:\n  node_modules:\n");

    expect(file_get_contents(app(Paths::class)->override('shop')))->not->toContain('user:')->not->toContain('dockyard-node-modules');
});

test('the vite service of a compose file of the user also looks for changes itself, and nothing else in it changes', function () {
    $this->useDockyardMachine();
    $this->linked('shop', "services:\n  web:\n    image: nginx\n    ports: ['8080:80']\n  assets:\n    image: node:24\n    volumes: ['.:/app']\n    labels: { dockyard.vite: 'true' }\n  worker:\n    image: node:24\n    volumes: ['.:/app']\n");

    $services = Yaml::parseFile(app(Paths::class)->override('shop'), Yaml::PARSE_CUSTOM_TAGS)['services'];

    expect($services['assets']['environment'])->toBe(['CHOKIDAR_USEPOLLING' => '1', 'CHOKIDAR_INTERVAL' => '300'])
        ->and($services['assets'])->not->toHaveKey('user')
        ->and($services)->not->toHaveKey('worker')
        ->and($services['web'])->not->toHaveKey('environment');
});

test('vite looks for changes itself in dockyard\'s machine, unless its own config decides', function (array $files, bool $polls) {
    $this->useDockyardMachine();
    $this->linkedWithGeneratedCompose('front', $files);

    $override = file_get_contents(app(Paths::class)->override('front'));

    expect(str_contains($override, 'CHOKIDAR_USEPOLLING'))->toBe($polls);
})->with([
    'without a config' => [[], true],
    'a config that says nothing' => [['vite.config.js' => 'export default {}'], true],
    'a config that decides' => [['vite.config.ts' => 'export default { server: { watch: { usePolling: true, interval: 300 } } }'], false],
]);
