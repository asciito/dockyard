<?php

use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running']],
        results: [$this->dockerCommand("'run'*") => Process::result(exitCode: 4)],
    );
});

/**
 * The arguments of the `docker run` that ran, without the binary.
 *
 * @return list<string>
 */
function dockerRun(): array
{
    $run = null;

    Process::assertRan(function (PendingProcess $process) use (&$run) {
        $command = (array) $process->command;

        if (($command[1] ?? null) === 'run') {
            $run = array_slice($command, 1);

            return true;
        }

        return false;
    });

    return $run;
}

test('a tool runs in a removed container with the folder mounted, in a folder that is not registered', function () {
    $path = $this->projectFolder('fresh-clone', ['composer.json' => '{"require":{"php":"^8.3"}}']);
    $cache = app(Paths::class)->toolCache('php');

    $this->artisan('dockyard:tool', ['tool' => 'composer', 'args' => ['install', '--no-dev'], '--cwd' => $path])
        ->assertExitCode(4);

    expect(dockerRun())->toBe([
        'run', '--rm', '-i',
        '--user', posix_getuid().':'.posix_getgid(),
        '--volume', "{$path}:/app",
        '--workdir', '/app',
        '--volume', "{$cache}:/cache",
        '--env', 'HOME=/cache',
        '--env', 'COMPOSER_HOME=/cache/composer',
        '--env', 'npm_config_cache=/cache/npm',
        '--network', 'dockyard',
        'serversideup/php:8.3.37-cli',
        'composer', 'install', '--no-dev',
    ])->and($cache)->toBeDirectory();
});

test('inside a running project it mounts the root, works in the subfolder and joins the project network', function () {
    $path = $this->linked('shop', files: ['.nvmrc' => "24\n", 'resources/js/app.js' => ''])->path;

    $this->artisan('dockyard:tool', ['tool' => 'npm', 'args' => ['ci'], '--cwd' => $path.'/resources/js'])
        ->assertExitCode(4);

    $run = dockerRun();

    expect($run)->toContain("{$path}:/app", '/app/resources/js', 'node:24.23.0-alpine')
        ->and(array_slice($run, -7))->toBe(['--network', 'dockyard', '--network', 'shop_default', 'node:24.23.0-alpine', 'npm', 'ci']);
});

test('a stopped project and a missing shared network add no network', function () {
    $this->fakeDocker(results: [
        $this->dockerCommand("'run'*") => Process::result(),
        $this->dockerCommand("'network' 'inspect'*") => Process::result(exitCode: 1),
    ]);
    $path = $this->linked('shop')->path;

    $this->artisan('dockyard:tool', ['tool' => 'node', 'args' => ['-v'], '--cwd' => $path])->assertSuccessful();

    expect(dockerRun())->not->toContain('--network')
        ->and(array_slice(dockerRun(), -3))->toBe(['node:22.23.5-alpine', 'node', '-v']);
});

test('a Laravel project without a Node version gets the one of its Laravel', function () {
    $path = $this->projectFolder('app', ['composer.json' => '{"require":{"laravel/framework":"^13.0"}}', 'artisan' => '']);

    $this->artisan('dockyard:tool', ['tool' => 'npx', 'args' => ['vite', 'build'], '--cwd' => $path])->assertExitCode(4);

    expect(dockerRun())->toContain('node:24.23.0-alpine');
});

test('an unknown tool fails without running anything', function () {
    $this->artisan('dockyard:tool', ['tool' => 'pip', '--cwd' => $this->projectFolder('x', ['a' => ''])])
        ->expectsOutputToContain('There is no [pip] tool. Available: composer, node, npm, npx.')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => (((array) $p->command)[1] ?? null) === 'run');
});

test('a tool fails when Docker does not answer', function () {
    $this->fakeDocker(results: [$this->dockerCommand() => Process::result(exitCode: 1)]);

    $this->artisan('dockyard:tool', ['tool' => 'composer', '--cwd' => $this->projectFolder('x', ['a' => ''])])
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => (((array) $p->command)[1] ?? null) === 'run');
});

test('in a project with a generated compose, node tools use its node_modules volume', function () {
    $project = $this->linkedWithGeneratedCompose('front');
    $volume = $project->composeProjectName().'_node_modules';
    $this->fakeDocker(results: [
        $this->dockerCommand("'run'*") => Process::result(),
        $this->dockerCommand("'volume' 'ls'*") => Process::result("{$volume}\n"),
    ]);

    $this->artisan('dockyard:tool', ['tool' => 'npm', 'args' => ['ci'], '--cwd' => $project->path])->assertSuccessful();

    expect(dockerRun())->toContain("{$volume}:/app/node_modules");
});

test('without that volume, node tools use the folder', function () {
    $project = $this->linkedWithGeneratedCompose('front');
    $this->fakeDocker(results: [$this->dockerCommand("'run'*") => Process::result()]);

    $this->artisan('dockyard:tool', ['tool' => 'npm', 'args' => ['ci'], '--cwd' => $project->path])->assertSuccessful();

    expect(implode(' ', dockerRun()))->not->toContain('node_modules');
});
