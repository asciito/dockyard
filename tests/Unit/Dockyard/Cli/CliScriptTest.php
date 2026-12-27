<?php

use App\Dockyard\Cli\CliScript;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->dir = $this->projectFolder('cli');

    // Stands in for PHP: prints the arguments the script passes to artisan.
    file_put_contents("{$this->dir}/php", "#!/bin/sh\nshift\nprintf '%s\\n' \"\$@\"\n");
    chmod("{$this->dir}/php", 0755);
    file_put_contents("{$this->dir}/artisan", '');
    file_put_contents("{$this->dir}/dockyard", CliScript::render("{$this->dir}/php", "{$this->dir}/artisan", "{$this->dir}/home", "{$this->dir}/storage", "{$this->dir}/app.sqlite"));
});

test('artisan forwards its options and arguments to the artisan command', function () {
    $arguments = runCliScript($this->dir, 'artisan', '-s', 'worker', 'make:model', 'Post', '-s');

    expect($arguments)->toBe(['dockyard:artisan', "--cwd={$this->dir}", '--service=worker', '--user=', '--', 'make:model', 'Post', '-s']);
});

test('exec still runs arbitrary commands', function () {
    $arguments = runCliScript($this->dir, 'exec', '--user=root', 'ls', '-la');

    expect($arguments)->toBe(['dockyard:exec', "--cwd={$this->dir}", '--service=', '--user=root', '--', 'ls', '-la']);
});

test('exec reads the flags of docker exec before the command and passes the rest to it', function (array $arguments, array $artisan) {
    expect(runCliScript($this->dir, 'exec', ...$arguments))
        ->toBe(['dockyard:exec', "--cwd={$this->dir}", '--service=', '--user=', ...$artisan]);
})->with([
    '-it' => [['-it', 'bash'], ['--interactive', '--tty', '--', 'bash']],
    '-i and -t apart' => [['-i', '-t', 'bash'], ['--interactive', '--tty', '--', 'bash']],
    '-d' => [['--detach', 'sleep', '5'], ['--detach', '--', 'sleep', '5']],
    '-e and --env, repeated' => [['-e', 'A=1', '--env=B=2', 'env'], ['--container-env=A=1', '--container-env=B=2', '--', 'env']],
    '-w' => [['-w', '/tmp', 'pwd'], ['--workdir=/tmp', '--', 'pwd']],
    'flags after the command are its own' => [['ls', '-t', '-e', 'x'], ['--', 'ls', '-t', '-e', 'x']],
    'after --, nothing is a flag' => [['--', '-it'], ['--', '-it']],
]);

test('a flag of exec without its value fails', function () {
    $process = new Process(['sh', "{$this->dir}/dockyard", 'exec', '-e'], $this->dir, ['FORCE_COLOR' => false]);
    $process->run();

    expect($process->getExitCode())->toBe(1)->and($process->getErrorOutput())->toContain('-e needs a value.');
});

test('the tools pass everything after them to the tool, its own flags included', function (array $arguments, array $artisan) {
    expect(runCliScript($this->dir, ...$arguments))->toBe(['dockyard:tool', "--cwd={$this->dir}", '--', ...$artisan]);
})->with([
    'composer' => [['composer', 'install', '--no-dev'], ['composer', 'install', '--no-dev']],
    'node -e' => [['node', '-e', 'console.log(1)'], ['node', '-e', 'console.log(1)']],
    'npm -i' => [['npm', '-i'], ['npm', '-i']],
    'npx --version' => [['npx', '--version'], ['npx', '--version']],
    'tool, naming it' => [['tool', 'npm', 'ci'], ['npm', 'ci']],
]);

test('tool without a tool asks for the list', function () {
    expect(runCliScript($this->dir, 'tool'))->toBe(['dockyard:tool', "--cwd={$this->dir}", '--']);
});

test('autostart passes the folder it runs in', function () {
    expect(runCliScript($this->dir, 'autostart', '--off'))->toBe(['dockyard:autostart', "--cwd={$this->dir}", '--off']);
});

test('the commands that take several names pass them all', function (array $arguments, array $artisan) {
    $artisan = str_replace('{dir}', $this->dir, $artisan);

    expect(runCliScript($this->dir, ...$arguments))->toBe($artisan);
})->with([
    'up' => [['up', 'shop', 'blog'], ['dockyard:up', '--cwd={dir}', 'shop', 'blog']],
    'stop' => [['stop', 'shop', 'blog'], ['dockyard:down', '--cwd={dir}', 'shop', 'blog']],
    'restart' => [['restart', 'shop', 'blog'], ['dockyard:restart', '--cwd={dir}', 'shop', 'blog']],
    'apply' => [['apply', 'shop', 'blog'], ['dockyard:apply', '--cwd={dir}', 'shop', 'blog']],
    'addon up' => [['addon', 'up', 'mysql', 'redis'], ['dockyard:addon', 'up', 'mysql', 'redis']],
]);

test('the folder goes before the arguments, so a -- typed by the user cannot turn it into one', function (array $arguments, array $artisan) {
    $artisan = str_replace('{dir}', $this->dir, $artisan);

    expect(runCliScript($this->dir, ...$arguments))->toBe([...$artisan, '--', 'shop']);
})->with([
    'link' => [['link', '--', 'shop'], ['dockyard:link', '--cwd={dir}']],
    'up' => [['up', '--', 'shop'], ['dockyard:up', '--cwd={dir}']],
    'unsecure' => [['unsecure', '--', 'shop'], ['dockyard:secure', '--cwd={dir}', '--off']],
]);

test('doctor checks this Mac and check the current folder: one is no longer an alias of the other', function () {
    expect(runCliScript($this->dir, 'doctor', '--json'))->toBe(['dockyard:doctor', '--json'])
        ->and(runCliScript($this->dir, 'check'))->toBe(['dockyard:check', $this->dir]);
});

test('the databases have their own order', function (string $order) {
    expect(runCliScript($this->dir, $order, 'create', 'mysql', 'shop', '--user=shop'))->toBe(['dockyard:db', 'create', 'mysql', 'shop', '--user=shop'])
        ->and(runCliScript($this->dir, 'help', $order))->toBe(['dockyard:db', '--help']);
})->with(['db', 'databases']);

test('the certificate authority and the settings have their own orders', function (array $arguments, array $artisan) {
    expect(runCliScript($this->dir, ...$arguments))->toBe($artisan);
})->with([
    'ca' => [['ca', 'create', '--no-trust'], ['dockyard:ca', 'create', '--no-trust']],
    'trust' => [['trust'], ['dockyard:ca', 'trust']],
    'untrust' => [['untrust'], ['dockyard:ca', 'untrust']],
    'config' => [['config', 'set', 'editor', 'zed'], ['dockyard:config', 'set', 'editor', 'zed']],
]);

test('keeps a DOCKYARD_HOME the terminal already set', function () {
    expect(homeSeenByArtisan($this->dir, '/Users/jane/other-home'))->toBe('/Users/jane/other-home');
});

test('uses the app home when the terminal sets none', function (?string $terminalHome) {
    expect(homeSeenByArtisan($this->dir, $terminalHome))->toBe("{$this->dir}/home");
})->with([
    'unset' => null,
    'empty' => '',
]);

test("uses the app's storage and database even when the terminal sets others", function () {
    file_put_contents("{$this->dir}/php", "#!/bin/sh\nprintf '%s|%s|%s' \"\$LARAVEL_STORAGE_PATH\" \"\$DB_CONNECTION\" \"\$DB_DATABASE\"\n");

    $terminal = ['LARAVEL_STORAGE_PATH' => '/tmp/other', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'shop'];
    $process = (new Process(['sh', "{$this->dir}/dockyard", 'list'], $this->dir, $terminal))->mustRun();

    expect($process->getOutput())->toBe("{$this->dir}/storage|sqlite|{$this->dir}/app.sqlite");
});

test("the terminal's environment, application, cache, locale and log settings do not reach artisan", function () {
    $terminal = [
        'APP_ENV' => 'testing',
        'APP_DEBUG' => 'true',
        'CACHE_STORE' => 'redis',
        'APP_NAME' => 'Shop',
        'CACHE_PREFIX' => 'shop-cache-',
        'DB_CACHE_CONNECTION' => 'mysql',
        'DB_CACHE_TABLE' => 'shop_cache',
        'APP_LOCALE' => 'fr',
        'LOG_CHANNEL' => 'stderr',
        'LOG_LEVEL' => 'emergency',
    ];
    $format = implode('|', array_fill(0, count($terminal), '%s'));
    $values = implode(' ', array_map(fn (string $name): string => "\"\${{$name}-unset}\"", array_keys($terminal)));
    file_put_contents("{$this->dir}/php", "#!/bin/sh\nprintf '{$format}' {$values}\n");

    $process = (new Process(['sh', "{$this->dir}/dockyard", 'list'], $this->dir, $terminal))->mustRun();

    expect($process->getOutput())->toBe(implode('|', array_fill(0, count($terminal), 'unset')));
});

test('help lists every command the script forwards, like artisan list', function () {
    $help = (new Process(['sh', "{$this->dir}/dockyard", 'help'], env: ['FORCE_COLOR' => false]))->mustRun()->getOutput();

    expect($help)
        ->toContain("Available commands:\n projects (the one in the current folder, or the slug given)\n  link      [register] Register")
        ->toContain('  exec      [x] Run a command')
        ->toContain('  router    Manage the router: up, down, status, reload or sync')
        ->toContain('  config    Show or change the settings');
});

test('help of a command is its artisan help', function (string $command, string $artisanCommand) {
    expect(runCliScript($this->dir, 'help', $command))->toBe([$artisanCommand, '--help']);
})->with([
    'a command' => ['unlink', 'dockyard:unlink'],
    'an alias' => ['forget', 'dockyard:unlink'],
    'a shortcut' => ['logs', 'dockyard:compose'],
    'a tool' => ['composer', 'dockyard:tool'],
]);

test('help is plain outside a terminal', function () {
    $help = (new Process(['sh', "{$this->dir}/dockyard", 'help'], env: ['FORCE_COLOR' => false]))->mustRun()->getOutput();

    expect($help)->not->toContain("\033")->toContain('Available commands:');
});

test('help is coloured with FORCE_COLOR', function () {
    $coloured = (new Process(['sh', "{$this->dir}/dockyard", 'help'], env: ['FORCE_COLOR' => '1']))->mustRun()->getOutput();

    expect($coloured)
        ->toContain("\033[33mUsage:\033[0m")
        ->toContain("\033[32mlink\033[0m      [register]");
});

test('an unknown command fails with an error on stderr', function () {
    $process = new Process(['sh', "{$this->dir}/dockyard", 'frobnicate'], $this->dir, ['FORCE_COLOR' => false]);
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toBe('')
        ->and($process->getErrorOutput())->toBe("\n  ERROR  Unknown command: frobnicate. See dockyard help.\n\n");
});

test('the container runtime has no order: only the app manages it', function (string $command) {
    $process = new Process(['sh', "{$this->dir}/dockyard", $command], $this->dir, ['FORCE_COLOR' => false]);
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain("Unknown command: {$command}.");
})->with(['runtime', 'setup']);

test('fails, asking to reinstall it, once the app it was installed from is no longer there', function (string $gone) {
    unlink("{$this->dir}/{$gone}");

    $process = new Process(['sh', "{$this->dir}/dockyard", 'list'], $this->dir, ['FORCE_COLOR' => false]);
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toBe('')
        ->and($process->getErrorOutput())->toContain('The Dockyard app this command was installed from is no longer there. Open Dockyard and reinstall the command from Settings.');
})->with(['php', 'artisan']);

/**
 * Runs the generated `dockyard` script from $dir with a stand-in PHP that
 * prints the arguments it receives.
 *
 * @return list<string>
 */
function runCliScript(string $dir, string ...$arguments): array
{
    $process = new Process(['sh', "{$dir}/dockyard", ...$arguments], $dir);
    $process->mustRun();

    return explode("\n", rtrim($process->getOutput(), "\n"));
}

/**
 * Runs `dockyard list` from $dir with the terminal's DOCKYARD_HOME set to
 * $terminalHome (unset when null). The stand-in PHP is swapped for one that
 * prints the home artisan would receive.
 */
function homeSeenByArtisan(string $dir, ?string $terminalHome): string
{
    file_put_contents("{$dir}/php", "#!/bin/sh\nprintf '%s' \"\$DOCKYARD_HOME\"\n");

    $process = new Process(['sh', "{$dir}/dockyard", 'list'], $dir, ['DOCKYARD_HOME' => $terminalHome ?? false]);
    $process->mustRun();

    return $process->getOutput();
}
