<?php

use App\Dockyard\Cli\CliScript;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Process\Process;

test('every dockyard command the script runs is registered in artisan', function () {
    $script = CliScript::render('/usr/bin/php', '/app/artisan', '/home', '/storage', '/app.sqlite');

    preg_match_all('/dockyard:[a-z-]+/', $script, $matches);
    $referenced = array_values(array_unique($matches[0]));

    expect($referenced)->not->toBeEmpty()
        ->and(array_diff($referenced, array_keys(Artisan::all())))->toBe([]);
});

test('artisan reads the folder the script passes, even after a -- typed by the user', function (string $order) {
    $dir = $this->projectFolder('cli');

    // Stands in for PHP: prints the arguments the script passes to artisan.
    file_put_contents("{$dir}/php", "#!/bin/sh\nshift\nprintf '%s\\n' \"\$@\"\n");
    chmod("{$dir}/php", 0755);
    file_put_contents("{$dir}/artisan", '');
    file_put_contents("{$dir}/dockyard", CliScript::render("{$dir}/php", "{$dir}/artisan", "{$dir}/home", "{$dir}/storage", "{$dir}/app.sqlite"));

    $process = (new Process(['sh', "{$dir}/dockyard", $order, '--', 'shop'], $dir))->mustRun();
    $arguments = explode("\n", rtrim($process->getOutput(), "\n"));
    $command = Artisan::all()[array_shift($arguments)];

    $input = new ArgvInput(['artisan', ...$arguments], $command->getDefinition());

    expect($input->getOption('cwd'))->toBe($dir);
})->with(['link', 'unlink', 'rename', 'update', 'service', 'up', 'down', 'restart', 'secure', 'unsecure', 'share', 'apply', 'cancel', 'autostart', 'snapshot', 'exec', 'artisan', 'shell', 'compose', 'ps', 'logs']);
