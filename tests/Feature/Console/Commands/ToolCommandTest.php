<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\TerminalMode;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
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
        'serversideup/php:8.3.37-cli-alpine',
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

/**
 * Docker results where `docker compose --profile tools config` answers with
 * $services and a tool exits with 5.
 *
 * @param  array<string, array<string, mixed>>  $services
 * @return array<string, mixed>
 */
function projectTools(array $services, int $exitCode = 0): array
{
    return [
        "*'--profile' 'tools' 'config'*" => Process::result(json_encode(['services' => $services]), exitCode: $exitCode, errorOutput: $exitCode === 0 ? '' : 'yaml: line 3: bad indentation'),
        "*'compose'*'run' '--rm'*" => Process::result(exitCode: 5),
        "*'run' '--rm'*" => Process::result(exitCode: 4),
    ];
}

test('a tool the project defines runs with compose run, as this user unless its service sets one', function (array $service, array $user) {
    $path = $this->linked('shop')->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: projectTools(['web' => ['image' => 'nginx'], 'pint' => ['image' => 'php', 'profiles' => ['tools'], ...$service]]));

    $this->artisan('dockyard:tool', ['tool' => 'pint', 'args' => ['--test'], '--cwd' => $path])->assertExitCode(5);

    $this->assertComposeRan('shop', ['--progress', 'quiet', '--profile', 'tools', 'run', '--rm', '-T', ...$user, 'pint', '--test']);
})->with([
    'no user' => [[], ['--user', posix_getuid().':'.posix_getgid()]],
    'its own user' => [['user' => 'www-data'], []],
]);

test("the project's tool wins over the catalog's of the same name", function () {
    $path = $this->linked('shop')->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: projectTools(['composer' => ['image' => 'composer:2', 'profiles' => ['tools']]]));

    $this->artisan('dockyard:tool', ['tool' => 'composer', 'args' => ['install'], '--cwd' => $path])->assertExitCode(5);

    $this->assertComposeRan('shop', ['--progress', 'quiet', '--profile', 'tools', 'run', '--rm', '-T', '--user', posix_getuid().':'.posix_getgid(), 'composer', 'install']);
    Process::assertDidntRun(fn (PendingProcess $p) => (((array) $p->command)[1] ?? null) === 'run');
});

test('services of other profiles are not tools', function () {
    $path = $this->linked('shop')->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: projectTools(['mail' => ['image' => 'mailpit', 'profiles' => ['debug']]]));

    $this->artisan('dockyard:tool', ['tool' => 'mail', '--cwd' => $path])
        ->expectsOutputToContain('There is no [mail] tool. Available: composer, node, npm, npx.')
        ->assertFailed();
});

test('when the project files cannot be read, it warns and the catalog still runs', function () {
    $path = $this->linked('shop')->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: projectTools([], exitCode: 1));

    $this->artisan('dockyard:tool', ['tool' => 'node', 'args' => ['-v'], '--cwd' => $path])
        ->expectsOutputToContain('Could not read the tools of shop')
        ->assertExitCode(4);
});

test('without a tool, it lists the project tools and the catalog', function () {
    $path = $this->linked('shop')->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: projectTools(['pint' => ['image' => 'php', 'profiles' => ['tools']], 'npm' => ['image' => 'node', 'profiles' => ['tools']]]));

    expect(Artisan::call('dockyard:tool', ['--cwd' => $path]))->toBe(0);

    $output = preg_replace('/ \.+ /', ' ', Artisan::output());
    expect($output)->toContain('npm este proyecto')->toContain('pint este proyecto')->toContain('composer Dockyard')
        ->and($output)->not->toContain('npm Dockyard');

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('run', (array) $p->command, true));
});

test('a missing image is pulled or built first, and the tool then runs without compose progress', function (array $service, string $step) {
    $path = $this->linked('shop')->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
        ...projectTools(['pint' => [...$service, 'profiles' => ['tools']]]),
        "*'image' 'inspect'*" => Process::result(exitCode: 1),
    ]);

    $this->artisan('dockyard:tool', ['tool' => 'pint', '--cwd' => $path])->assertExitCode(5);

    $this->assertComposeRan('shop', ['--profile', 'tools', $step, 'pint']);
    $this->assertComposeRan('shop', ['--progress', 'quiet', '--profile', 'tools', 'run', '--rm', '-T', '--user', posix_getuid().':'.posix_getgid(), 'pint']);
})->with([
    'a service that builds it' => [['build' => ['context' => '.']], 'build'],
    'a service with an image' => [['image' => 'composer:2'], 'pull'],
]);

test('an image already here is neither pulled nor built', function () {
    $path = $this->linked('shop')->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: projectTools(['pint' => ['image' => 'php', 'profiles' => ['tools']]]));

    $this->artisan('dockyard:tool', ['tool' => 'pint', '--cwd' => $path])->assertExitCode(5);

    Process::assertDidntRun(fn (PendingProcess $p) => array_intersect(['build', 'pull'], (array) $p->command) !== []);
});

test('a tool whose image cannot be built fails before it runs', function () {
    $path = $this->linked('shop')->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
        "*'--profile' 'tools' 'build'*" => Process::result(errorOutput: 'failed to solve: Dockerfile not found', exitCode: 1),
        ...projectTools(['pint' => ['build' => ['context' => '.'], 'profiles' => ['tools']]]),
        "*'image' 'inspect'*" => Process::result(exitCode: 1),
    ]);

    $this->artisan('dockyard:tool', ['tool' => 'pint', '--cwd' => $path])
        ->expectsOutputToContain('Could not build the image of pint')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('run', (array) $p->command, true));
});

test('a catalog tool pulls its image first when it is missing', function () {
    $path = $this->projectFolder('fresh', ['a' => '']);
    $this->fakeDocker(results: [
        "*'image' 'inspect'*" => Process::result(exitCode: 1),
        $this->dockerCommand("'run'*") => Process::result(),
    ]);

    $this->artisan('dockyard:tool', ['tool' => 'composer', '--cwd' => $path])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, 1) === ['pull', 'serversideup/php:8.4.28-cli-alpine']);
});

test('before a tool starts, it tells what runs in the container and where', function (string $name, array $args, array $services, array $expected) {
    $path = $this->linked('shop', files: ['composer.json' => '{"require":{"php":"^8.3"}}'])->path;
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
        "*'image' 'inspect' '--format' '{{json .Config.Cmd}}' 'wordpress:cli'" => Process::result('["wp","shell"]'),
        ...projectTools($services),
    ]);
    $told = null;

    app(Dockyard::class)->tool($name, $args, $path, TerminalMode::Piped, function (string $command, string $where) use (&$told) {
        $told = [$command, $where];
    });

    expect($told)->toBe($expected);
})->with([
    'a catalog tool, with its image' => ['composer', ['install'], [], ['composer install', 'serversideup/php:8.3.37-cli-alpine']],
    'a project tool: its entrypoint and the arguments' => ['pint', ['--test'], ['pint' => ['image' => 'php', 'profiles' => ['tools'], 'entrypoint' => ['vendor/bin/pint'], 'command' => ['--dirty']]], ['vendor/bin/pint --test', 'pint, shop']],
    'a project tool without arguments: its command' => ['pint', [], ['pint' => ['image' => 'php', 'profiles' => ['tools'], 'entrypoint' => ['vendor/bin/pint'], 'command' => ['--dirty']]], ['vendor/bin/pint --dirty', 'pint, shop']],
    "a project tool that leaves both to its image: the image's command" => ['cli', [], ['cli' => ['image' => 'wordpress:cli', 'profiles' => ['tools']]], ['wp shell', 'cli, shop']],
    'a project tool given arguments, without its own entrypoint: the arguments' => ['cli', ['plugin', 'list'], ['cli' => ['image' => 'wordpress:cli', 'profiles' => ['tools']]], ['plugin list', 'cli, shop']],
]);
