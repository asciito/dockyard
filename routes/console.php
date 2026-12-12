<?php

use App\Console\BundleCheck;
use App\Console\CommandTable;
use App\Dockyard\Cli\CliScript;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Number;

/*
 * Development only: these commands work on the docs and on the built app,
 * which the packaged app, running in production, does not ship.
 */
if (app()->isProduction()) {
    return;
}

Artisan::command('docs:commands {--check : Fail if a table is out of date instead of rewriting it}', function () {
    $commands = array_filter(Artisan::all(), fn (string $name) => str_starts_with($name, 'dockyard:'), ARRAY_FILTER_USE_KEY);
    ksort($commands);

    // A command is for users when the dockyard script runs it; the rest are
    // run only by the app.
    $script = CliScript::render('php', 'artisan', 'home', 'storage', 'database');
    $forUsers = array_filter(
        $commands,
        fn (string $name) => preg_match('/'.preg_quote($name, '/').'(?![\w-])/', $script) === 1,
        ARRAY_FILTER_USE_KEY,
    );
    $internal = array_diff_key($commands, $forUsers);

    $tables = [
        'docs/manual/cli.md' => new CommandTable($forUsers, '| Comando | Qué hace |', asTyped: true),
        'docs/en/manual/cli.md' => new CommandTable($forUsers, '| Command | What it does |', asTyped: true),
        'docs/arquitectura/cli.md' => new CommandTable($internal, '| Comando | Qué hace |'),
        'docs/en/architecture/cli.md' => new CommandTable($internal, '| Command | What it does |'),
    ];

    foreach ($tables as $path => $table) {
        $file = base_path($path);
        $current = (string) file_get_contents($file);
        $updated = $table->update($current);

        if ($updated === $current) {
            continue;
        }

        if ($this->option('check')) {
            $this->components->error("The command table in {$path} is out of date: run php artisan docs:commands.");

            return 1;
        }

        file_put_contents($file, $updated);
        $this->components->info("Command table in {$path} rebuilt from the command signatures. Describe any new command in its second column.");
    }

    $this->components->info('The command tables are up to date.');

    return 0;
})->purpose('Rebuild the tables of dockyard commands in the docs from their signatures');

Artisan::command('bundle:check', function () {
    $dist = base_path('nativephp/electron/dist');
    $builds = (array) glob($dist.'/mac-arm64/*.app/Contents/Resources/build');

    if ($builds === []) {
        $this->components->error('There is no build to check: run composer native:build first.');

        return 1;
    }

    // Where NATIVEPHP_PHP_BINARY_PATH=./ makes NativePHP read the PHP.
    $check = new BundleCheck((string) $builds[0], base_path((string) config('nativephp.php_archive')));
    $problems = $check->problems();

    if ($problems !== []) {
        $this->components->error('The bundle holds what it should not:');
        $this->components->bulletList($problems);

        return 1;
    }

    $this->components->info('The bundle holds only what it should.');

    foreach ((array) glob($dist.'/*-'.config('nativephp.version').'-arm64.{dmg,zip}', GLOB_BRACE) as $installer) {
        $this->components->twoColumnDetail(basename((string) $installer), Number::fileSize((int) filesize((string) $installer), precision: 1));
    }

    return 0;
})->purpose('Check that the last desktop build holds only what the app needs');
