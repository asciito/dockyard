<?php

use App\Dockyard\Detection\ProjectDetector;

dataset('projects', function () {
    return [
        'laravel' => [['composer.json' => '{"require":{"php":"^8.3","laravel/framework":"^12.0"}}', 'package.json' => '{"devDependencies":{"vite":"^6"}}'], 'php', 'laravel', 'Laravel'],
        'statamic counts as laravel' => [['composer.json' => '{"require":{"laravel/framework":"^11","statamic/cms":"^5"}}'], 'php', 'laravel', 'Laravel'],
        'laravel in require-dev' => [['composer.json' => '{"require-dev":{"laravel/framework":"^12"}}'], 'php', 'laravel', 'Laravel'],
        'wordpress files' => [['wp-config.php' => '<?php'], 'php', 'wordpress', 'WordPress'],
        'wordpress content folder' => [['wp-content/index.php' => '<?php'], 'php', 'wordpress', 'WordPress'],
        'wordpress by composer' => [['composer.json' => '{"require":{"roots/wordpress":"^6.7"}}'], 'php', 'wordpress', 'WordPress'],
        'vite' => [['package.json' => '{"devDependencies":{"vite":"^6.0.0"}}'], 'javascript', 'vite', 'Vite'],
        'vite with typescript' => [['package.json' => '{"devDependencies":{"vite":"^6","typescript":"^5"}}'], 'typescript', 'vite', 'Vite'],
        'vite with a tsconfig' => [['package.json' => '{"devDependencies":{"vite":"^6"}}', 'tsconfig.json' => '{}'], 'typescript', 'vite', 'Vite'],
        'vite with vue' => [['package.json' => '{"dependencies":{"vue":"^3"},"devDependencies":{"vite":"^6"}}'], 'javascript', 'vite', 'Vite'],
        'vite with react' => [['package.json' => '{"dependencies":{"react":"^19"},"devDependencies":{"vite":"^6"}}'], 'javascript', 'vite', 'Vite'],
    ];
});

it('detects laravel, wordpress and vite', function (array $files, string $language, string $framework, string $label) {
    $stack = (new ProjectDetector)->detect($this->projectFolder('app', $files));

    expect($stack->language)->toBe($language);
    expect($stack->framework)->toBe($framework);
    expect($stack->label())->toBe($label);
})->with('projects');

it('gives any other folder an unknown stack', function (array $files) {
    $stack = (new ProjectDetector)->detect($this->projectFolder('app', $files));

    expect($stack->language)->toBe('unknown');
    expect($stack->framework)->toBeNull();
    expect($stack->label())->toBe('Unknown');
    expect($stack->defaultPort)->toBeNull();
})->with([
    'php without laravel' => [['composer.json' => '{"require":{"symfony/framework-bundle":"7.1.*"}}', 'index.php' => '<?php']],
    'node without vite' => [['package.json' => '{"dependencies":{"next":"15.0.0","react":"19"}}']],
    'python' => [['manage.py' => 'import django', 'requirements.txt' => "Django==5.1\n"]],
    'static site' => [['index.html' => '<h1>hi</h1>']],
    'dockerfile' => [['Dockerfile' => "FROM nginx\n"]],
    'nothing' => [['README.md' => '# nothing']],
]);

it('reads the laravel version from the lockfile and the runtime from the manifest', function () {
    $path = $this->projectFolder('app', [
        'composer.json' => '{"require":{"php":"^8.3","laravel/framework":"^12.0"}}',
        'composer.lock' => '{"packages":[{"name":"laravel/framework","version":"v12.4.1"}]}',
    ]);

    $stack = (new ProjectDetector)->detect($path);

    expect($stack->version)->toBe('12.4.1');
    expect($stack->runtimeVersion)->toBe('8.3');
});

it('raises the php the project asks for to the one its locked packages need', function (string $lock, string $php) {
    $path = $this->projectFolder('app', [
        'composer.json' => '{"require":{"php":"^8.3","laravel/framework":"^13.0"}}',
        'composer.lock' => $lock,
    ]);

    expect((new ProjectDetector)->phpVersion($path))->toBe($php);
})->with([
    'a newer one' => ['{"packages":[{"name":"a/a","require":{"php":">=8.4.1"}},{"name":"b/b","require":{"php":"^8.2"}}]}', '8.4.1'],
    'only for development' => ['{"packages":[],"packages-dev":[{"name":"a/a","require":{"php":">=8.4"}}]}', '8.4'],
    'an older one' => ['{"packages":[{"name":"a/a","require":{"php":"^8.1"}}]}', '8.3'],
    'any of several' => ['{"packages":[{"name":"a/a","require":{"php":"~8.5.0 || ~8.2.0|^8.4"}}]}', '8.3'],
    'an upper limit' => ['{"packages":[{"name":"a/a","require":{"php":"<8.6"}},{"name":"b/b","require":{"php":"*"}}]}', '8.3'],
    'another shape' => ['{"packages":[{"name":"a/a","require":"php"},{"name":"b/b","require":{"php":8.4}},"c/c"]}', '8.3'],
]);

it('leaves the php to the default when composer.json does not ask for one', function () {
    $path = $this->projectFolder('app', [
        'composer.json' => '{"require":{"laravel/framework":"^13.0"}}',
        'composer.lock' => '{"packages":[{"name":"a/a","require":{"php":"^8.2"}}]}',
    ]);

    expect((new ProjectDetector)->phpVersion($path))->toBeNull();
});

it('reads the node a laravel project asks for apart from its php', function () {
    $path = $this->projectFolder('app', [
        'composer.json' => '{"require":{"php":"^8.3","laravel/framework":"^12.0"}}',
        '.nvmrc' => "24\n",
    ]);

    $stack = (new ProjectDetector)->detect($path);

    expect($stack->runtimeVersion)->toBe('8.3')
        ->and($stack->nodeVersion)->toBe('24');
});

it('reads the wordpress version from its files', function () {
    $path = $this->projectFolder('app', [
        'wp-config.php' => '<?php',
        'wp-includes/version.php' => "<?php\n\$wp_version = '6.7.1';\n",
    ]);

    expect((new ProjectDetector)->detect($path)->version)->toBe('6.7.1');
});

it('reads the vite version and the node runtime', function (array $files, string $runtime) {
    $stack = (new ProjectDetector)->detect($this->projectFolder('app', ['package.json' => '{"devDependencies":{"vite":"^6.2.0"},"engines":{"node":">=22"}}', ...$files]));

    expect($stack->version)->toBe('6.2.0');
    expect($stack->runtimeVersion)->toBe($runtime)
        ->and($stack->nodeVersion)->toBe($runtime);
})->with([
    'from .nvmrc' => [['.nvmrc' => "24\n"], '24'],
    'from .node-version' => [['.node-version' => "26.1.0\n"], '26.1.0'],
    'from engines' => [[], '22'],
]);

it('gives each stack its port and the initials of its name', function (array $files, int $port, string $initials) {
    $stack = (new ProjectDetector)->detect($this->projectFolder('app', $files));

    expect($stack->defaultPort)->toBe($port);
    expect($stack->initials())->toBe($initials);
})->with([
    'laravel' => [['composer.json' => '{"require":{"laravel/framework":"^12.0"}}'], 80, 'LA'],
    'vite' => [['package.json' => '{"devDependencies":{"vite":"^6"}}'], 5173, 'VI'],
]);

it('reads manifests of another shape as if the keys were missing', function (array $files, string $framework) {
    $stack = (new ProjectDetector)->detect($this->projectFolder('app', $files));

    expect($stack->framework)->toBe($framework);
})->with([
    'composer require as a string' => [['composer.json' => '{"require":"laravel/framework","require-dev":{"laravel/framework":"^12"}}'], 'laravel'],
    'composer require-dev as a number' => [['composer.json' => '{"require":{"laravel/framework":"^12"},"require-dev":1}'], 'laravel'],
    'package dependencies as a string' => [['package.json' => '{"dependencies":"vue","devDependencies":{"vite":"^6"}}'], 'vite'],
    'package devDependencies as a boolean' => [['package.json' => '{"dependencies":{"vite":"^6"},"devDependencies":true}'], 'vite'],
]);

it('falls back to the manifest when the lockfile has another shape', function (string $lock) {
    $path = $this->projectFolder('app', [
        'composer.json' => '{"require":{"laravel/framework":"^12.0"}}',
        'composer.lock' => $lock,
    ]);

    expect((new ProjectDetector)->detect($path)->version)->toBe('12.0');
})->with([
    'packages as a string' => ['{"packages":"laravel/framework"}'],
    'an entry as a string' => ['{"packages":["laravel/framework"]}'],
    'an entry without a version' => ['{"packages":[{"name":"laravel/framework"}]}'],
    'a version that is not a string' => ['{"packages":[{"name":"laravel/framework","version":["12.4.1"]}]}'],
]);

it('names the wordpress file it found as the evidence', function (string $file, string $evidence) {
    $stack = (new ProjectDetector)->detect($this->projectFolder('app', [$file => '<?php']));

    expect($stack->evidence)->toBe([$evidence]);
})->with([
    'wp-config.php' => ['wp-config.php', 'wp-config.php'],
    'wp-config-sample.php' => ['wp-config-sample.php', 'wp-config-sample.php'],
    'wp-content' => ['wp-content/index.php', 'wp-content'],
]);
