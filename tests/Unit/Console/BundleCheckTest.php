<?php

use App\Console\BundleCheck;

beforeEach(function () {
    $this->build = $this->projectFolder('build');
    $this->archive = $this->projectFolder('bin').'/php-8.5.zip';
});

/**
 * Fill $build as the `build` folder of a packaged app that holds only what
 * it should, plus the extra files given, and write to $archive the PHP
 * archive `php:fetch` would leave.
 *
 * @param  array<string, string>  $extra  Contents by path, relative to `build`.
 * @return array{0: string, 1: string} The build folder and the PHP archive.
 */
function bundle(string $build, string $archive, array $extra = [], string $bundledPhp = 'the fetched php'): array
{
    $files = [
        'app/.env' => "APP_NAME=Dockyard\nAPP_LOCALE=es\nDB_CONNECTION=sqlite\n",
        'app/artisan' => '<?php',
        'app/app/Dockyard/Dockyard.php' => '<?php',
        'app/public/build/manifest.json' => '{}',
        'app/storage/framework/views/_native.json' => '{}',
        'app/storage/app/.gitignore' => '*',
        'app/database/migrations/0001_01_01_000000_create_sessions_table.php' => '<?php',
        'app/vendor/composer/installed.json' => json_encode(['packages' => [], 'dev' => false, 'dev-package-names' => []]),
        'php/php' => $bundledPhp,
        ...$extra,
    ];

    foreach ($files as $path => $contents) {
        $folder = dirname("{$build}/{$path}");

        if (! is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        file_put_contents("{$build}/{$path}", $contents);
    }

    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::CREATE);
    $zip->addFromString('php', 'the fetched php');
    $zip->close();

    return [$build, $archive];
}

it('passes a bundle that holds only what the app needs', function () {
    expect((new BundleCheck(...bundle($this->build, $this->archive)))->problems())->toBe([]);
});

it('reports what the bundle should not hold', function (array $extra, string $problem) {
    expect((new BundleCheck(...bundle($this->build, $this->archive, $extra)))->problems())->toBe([$problem]);
})->with([
    'documentation' => [['app/docs/README.md' => '# Dockyard'], 'docs should not be in the bundle.'],
    'development tooling' => [['app/phpstan.neon' => ''], 'phpstan.neon should not be in the bundle.'],
    'the agents guide' => [['app/AGENTS.md' => '# AGENTS.md'], 'AGENTS.md should not be in the bundle.'],
    'a Finder file at the top' => [['app/.DS_Store' => ''], '.DS_Store should not be in the bundle.'],
    'a Finder file in a folder' => [['app/public/.DS_Store' => ''], 'public/.DS_Store should not be in the bundle.'],
    'the interface sources' => [['app/resources/css/app.css' => ''], 'resources/css should not be in the bundle: it is only for development.'],
    'the model factories' => [['app/database/factories/ProjectFactory.php' => '<?php'], 'database/factories should not be in the bundle: it is only for development.'],
    'the Vite dev server file' => [['app/public/hot' => 'http://[::1]:5173'], 'public/hot should not be in the bundle: the app would ask the Vite dev server for its interface.'],
    'a local database' => [['app/database/database.sqlite' => ''], 'database/database.sqlite should not be in the bundle.'],
    'a log' => [['app/storage/logs/laravel.log' => ''], 'storage/logs/laravel.log should not be in the bundle.'],
    'a compiled view' => [['app/storage/framework/views/abc.php' => ''], 'storage/framework/views/abc.php should not be in the bundle.'],
    'a secret in the .env' => [['app/.env' => "APP_NAME=Dockyard\nMAIL_PASSWORD=\n"], '.env sets MAIL_PASSWORD: add it to cleanup_env_keys.'],
    'debug in the .env' => [['app/.env' => "APP_DEBUG=true\n"], '.env sets APP_DEBUG: add it to cleanup_env_keys.'],
    'the browser panel' => [['app/.env' => "DOCKYARD_BROWSER_PANEL=true\n"], '.env sets DOCKYARD_BROWSER_PANEL: add it to cleanup_env_keys.'],
    'development dependencies' => [
        ['app/vendor/composer/installed.json' => json_encode(['packages' => [], 'dev' => true, 'dev-package-names' => ['pestphp/pest']])],
        'vendor/ holds the Composer development dependencies.',
    ],
]);

it('reports an interface that was not built', function () {
    [$build, $archive] = bundle($this->build, $this->archive);
    unlink($build.'/app/public/build/manifest.json');

    expect((new BundleCheck($build, $archive))->problems())
        ->toBe(['public/build/manifest.json is missing: the interface was not built.']);
});

it('reports a PHP other than the one php:fetch downloaded', function () {
    expect((new BundleCheck(...bundle($this->build, $this->archive, bundledPhp: 'the php NativePHP ships')))->problems())
        ->toBe(['php/php is not the PHP that composer php:fetch downloaded: the build used another one.']);
});

it('asks for php:fetch when there is no archive to compare the PHP with', function () {
    [$build, $archive] = bundle($this->build, $this->archive);
    unlink($archive);

    expect((new BundleCheck($build, $archive))->problems())
        ->toBe(["{$archive} is missing: run composer php:fetch to compare the bundled PHP with it."]);
});
