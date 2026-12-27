<?php

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\RunState;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

test('a docker query that times out once is retried', function () {
    fakeDockerTimeouts(1);

    expect(app(Docker::class)->available())->toBeTrue();
});

test('docker queries that keep timing out degrade instead of throwing', function () {
    fakeDockerTimeouts(PHP_INT_MAX);
    $docker = app(Docker::class);

    expect($docker->available())->toBeFalse();
    expect($docker->containersByComposeProject())->toBe([]);
});

test('docker not answering reads as nothing running, but not as names free', function () {
    $this->fakeDocker(results: [$this->dockerCommand() => Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1)]);
    $docker = app(Docker::class);

    expect($docker->containersByComposeProject())->toBe([]);
    expect(fn () => $docker->containersByComposeProjectOrFail())->toThrow(DockyardException::class, 'Cannot connect to the Docker daemon');
    expect(fn () => $docker->volumes())->toThrow(DockyardException::class, 'Docker did not answer');
    expect(fn () => $docker->volumesOf('shop'))->toThrow(DockyardException::class, 'Docker did not answer');
});

test('a docker command that times out throws a dockyard exception', function () {
    fakeDockerTimeouts(1);

    expect(fn () => app(Docker::class)->run(['restart', 'dockyard-caddy'], timeout: 30))->toThrow(DockyardException::class, 'did not finish within 30 seconds');
});

test('compose keeps its colors only with a terminal', function () {
    $docker = app(Docker::class);

    expect($docker->terminalEnv())->not->toHaveKey('COMPOSE_ANSI');
    expect($docker->env()['COMPOSE_ANSI'])->toBe('never');
});

test('in the windows, docker answers from the status the supervisor publishes', function () {
    $this->readDockerStatusAsTheWindows();
    $this->publishDockerStatus(['shop' => ['web' => 'running']]);
    $this->fakeDocker();
    $docker = app(Docker::class);

    expect($docker->available())->toBeTrue()
        ->and(array_keys($docker->containersByComposeProject()))->toBe(['shop']);
    Process::assertNothingRan();
});

test('in the windows, docker down as the supervisor saw it runs nothing', function () {
    $this->readDockerStatusAsTheWindows();
    $this->publishDockerStatus(available: false);
    $this->fakeDocker();
    $docker = app(Docker::class);

    expect($docker->available())->toBeFalse()
        ->and($docker->containersByComposeProject())->toBe([]);
    Process::assertNothingRan();
});

test('in the windows, a stale status asks docker once for the whole request', function () {
    $this->readDockerStatusAsTheWindows();
    $this->fakeDocker(['shop' => ['web' => 'running']]);
    $docker = app(Docker::class);

    expect($docker->available())->toBeTrue()
        ->and(array_keys($docker->containersByComposeProject()))->toBe(['shop'])
        ->and($docker->available())->toBeTrue();
    Process::assertRanTimes(fn (PendingProcess $process) => isDockerCommand($process, 'ps'), 1);
    Process::assertDidntRun(fn (PendingProcess $process) => isDockerCommand($process, 'version'));
});

test('in the windows, asking docker again skips the published status', function () {
    $this->readDockerStatusAsTheWindows();
    $this->publishDockerStatus(['shop' => ['web' => 'running']]);
    $this->fakeDocker(['shop' => ['web' => 'exited']]);

    $containers = app(Docker::class)->freshContainersByComposeProject();

    expect($containers['shop'][0]['state'])->toBe('exited');
});

test('the compose projects running are those with a running container, named as strings', function () {
    $this->fakeDocker(['2024' => ['web' => 'running', 'db' => 'exited'], 'shop' => ['web' => 'exited']]);

    expect(app(Docker::class)->runningComposeProjects())->toBe(['2024']);
});

test('what keeps restarting counts as started, but not as a running service', function () {
    $this->fakeDocker(['shop' => ['web' => 'restarting', 'db' => 'exited']]);

    expect(app(Docker::class)->runningComposeProjects())->toBe(['shop'])
        ->and(app(Docker::class)->startedServices('shop'))->toBe(['web'])
        ->and(app(Docker::class)->runningServices('shop'))->toBe([]);
});

test('the services running are those of the compose project with a running container', function () {
    $this->fakeDocker(['shop' => ['web' => 'running', 'vite' => 'running', 'db' => 'exited'], 'blog' => ['db' => 'running']]);

    expect(app(Docker::class)->runningServices('shop'))->toBe(['web', 'vite'])
        ->and(app(Docker::class)->runningServices('missing'))->toBe([]);
});

test('docker not answering reads as no compose project or service running', function () {
    $this->fakeDocker(results: [$this->dockerCommand() => Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1)]);
    $docker = app(Docker::class);

    expect($docker->runningComposeProjects())->toBe([])
        ->and($docker->runningServices('shop'))->toBe([]);
});

test('commands ask docker even while the supervisor publishes', function () {
    $this->publishDockerStatus(available: false);
    $this->fakeDocker();

    expect(app(Docker::class)->available())->toBeTrue();
    Process::assertRan(fn (PendingProcess $process) => isDockerCommand($process, 'version'));
});

/** Whether $process runs `docker $subcommand`. */
function isDockerCommand(PendingProcess $process, string $subcommand): bool
{
    return is_array($process->command) && ($process->command[1] ?? null) === $subcommand;
}

/** The first $times docker processes time out (as they do when the Mac wakes); later ones succeed. */
function fakeDockerTimeouts(int $times): void
{
    $remaining = $times;

    test()->fakeDocker(results: [test()->dockerCommand() => function (PendingProcess $process) use (&$remaining) {
        if ($remaining-- > 0) {
            $symfony = new SymfonyProcess((array) $process->command);
            $symfony->setTimeout((float) $process->timeout);

            throw new ProcessTimedOutException(new SymfonyProcessTimedOutException($symfony, SymfonyProcessTimedOutException::TYPE_GENERAL), Process::result());
        }

        return Process::result('29.5.2');
    }]);
}

test('bringing a compose project down removes its containers with their anonymous volumes, then the rest', function () {
    $ran = [];
    $this->fakeDocker(results: [$this->dockerCommand() => function (PendingProcess $process) use (&$ran) {
        $ran[] = array_slice((array) $process->command, 1);

        return Process::result(in_array('ps', (array) $process->command, true) ? implode("\n", [
            json_encode(['ID' => 'a1', 'ComposeProject' => 'shop', 'ComposeService' => 'web']),
            json_encode(['ID' => 'b2', 'ComposeProject' => 'shop', 'ComposeService' => 'gone']),
            json_encode(['ID' => 'c3', 'ComposeProject' => 'shop-api', 'ComposeService' => 'web']),
        ]) : '');
    }]);

    app(Docker::class)->composeDown('shop', null, 7, ['--rmi', 'local']);

    expect(array_slice($ran, 1))->toBe([
        ['stop', '--timeout', '7', 'a1', 'b2'],
        ['rm', '--force', '--volumes', 'a1', 'b2'],
        ['compose', '-p', 'shop', 'down', '--remove-orphans', '--timeout', '7', '--rmi', 'local'],
    ]);
});

test('a label whose value has a comma does not move a container to another compose project', function () {
    $labels = [
        'com.docker.compose.project' => 'shop',
        'com.docker.compose.service' => 'web',
        'com.example.note' => 'a,com.docker.compose.project=victim',
    ];
    $this->fakeDocker(results: ["*'ps' '-a'*" => function (PendingProcess $process) use ($labels) {
        $format = (string) end($process->command);

        if ($format === '{{json .}}') {
            return Process::result(json_encode(['ID' => 'a1', 'Names' => 'shop-web-1', 'State' => 'running', 'Labels' => implode(',', array_map(
                fn (string $key, string $value) => "{$key}={$value}", array_keys($labels), $labels,
            ))]));
        }

        return Process::result(json_encode(['ID' => 'a1', 'Names' => 'shop-web-1', 'State' => 'running', 'ComposeProject' => $labels['com.docker.compose.project'], 'ComposeService' => $labels['com.docker.compose.service']]));
    }]);
    $docker = app(Docker::class);

    expect(array_keys($docker->freshContainersByComposeProject()))->toBe(['shop']);

    $docker->composeDown('victim', null, 10);

    Process::assertDidntRun(fn (PendingProcess $process) => in_array(((array) $process->command)[1], ['stop', 'rm'], true));
});

test('a listing line without an id or a compose project is left out, not guessed', function () {
    $listing = implode("\n", [
        'not json',
        json_encode(['ID' => 'a1', 'Labels' => 'com.docker.compose.project=shop']),
        json_encode(['ID' => 'b2', 'ComposeProject' => '']),
        json_encode(['ComposeProject' => 'shop']),
        json_encode(['ID' => 'c3', 'ComposeProject' => 'shop', 'ComposeService' => '']),
    ]);

    $containers = app(Docker::class)->containersFromListing($listing);

    expect(array_column($containers['shop'], 'id'))->toBe(['c3']);
    expect($containers['shop'][0]['service'])->toBeNull();
    expect(array_keys($containers))->toBe(['shop']);
});

test('a compose project with no containers only goes down', function () {
    $this->fakeDocker(containers: ['other' => ['web' => 'running']]);

    app(Docker::class)->composeDown('shop', null, 10);

    Process::assertDidntRun(fn (PendingProcess $process) => in_array(((array) $process->command)[1], ['stop', 'rm'], true));
    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '10']);
});

test('bringing a compose project down stops at the first step that fails', function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running']],
        results: ["*'stop'*" => Process::result(errorOutput: 'container is restarting', exitCode: 1)],
    );

    $result = app(Docker::class)->composeDown('shop', null, 10);

    expect($result->failed())->toBeTrue();
    Process::assertDidntRun(fn (PendingProcess $process) => in_array(((array) $process->command)[1], ['rm', 'compose'], true));
});

test('a slow stop gets a process timeout longer than the time it asked for', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']]);

    app(Docker::class)->composeDown('shop', null, 300);

    Process::assertRan(fn (PendingProcess $process) => ((array) $process->command)[1] === 'stop' && $process->timeout > 300);
});

test('a container that vanished before its stop does not abort bringing a compose project down', function (string $step) {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running', 'db' => 'running']],
        results: ["*'{$step}'*" => Process::result(errorOutput: 'Error response from daemon: No such container: 1', exitCode: 1)],
    );

    $result = app(Docker::class)->composeDown('shop', null, 10);

    expect($result->successful())->toBeTrue();
    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '10']);
})->with(['stop', 'rm']);

test('a container that vanished before its stop does not fail bringing several compose projects down', function (string $step) {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running', 'db' => 'running']],
        results: ["*'{$step}'*" => Process::result(errorOutput: 'Error response from daemon: No such container: 1', exitCode: 1)],
    );

    $results = app(Docker::class)->downMany(['shop']);

    expect($results)->toBe(['shop' => true]);
    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '5']);
})->with(['stop', 'rm']);

test('a compose project brought down without its files reads no compose file of the user', function (string $bringDown) {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']]);
    $docker = app(Docker::class);

    $bringDown === 'one' ? $docker->composeDown('shop', null, 10) : $docker->downMany(['shop']);

    Process::assertRan(fn (PendingProcess $process) => ((array) $process->command)[1] === 'compose'
        && $process->path === '/var/empty'
        && ($process->environment['COMPOSE_FILE'] ?? null) === false);
})->with(['one', 'several']);

test("a one-off container (compose run, a project tool) is not part of its project's containers", function () {
    $listing = implode("\n", [
        json_encode(['ID' => 'c1', 'ComposeProject' => 'shop', 'ComposeService' => 'web', 'State' => 'running', 'OneOff' => 'False']),
        json_encode(['ID' => 'c2', 'ComposeProject' => 'shop', 'ComposeService' => 'pint', 'State' => 'running', 'OneOff' => 'True']),
    ]);

    $containers = app(Docker::class)->containersFromListing($listing);

    expect(array_column($containers['shop'], 'id'))->toBe(['c1']);
});

test('the container that is about to replace another is not listed until it does', function () {
    $container = fn (string $id, string $name, string $service, string $state) => json_encode([
        'ID' => $id, 'Names' => $name, 'ComposeProject' => 'shop', 'ComposeService' => $service, 'State' => $state,
    ]);
    $replacement = $container('aaa7c38def92', '852626bed5fc_shop-web-1', 'web', 'created');
    $replaced = $container('852626bed5fc', 'shop-web-1', 'web', 'running');
    $sibling = $container('5d1f0c9b7a34', 'shop-web-2', 'web', 'running');
    $listed = fn (string ...$rows) => array_column(app(Docker::class)->containersFromListing(implode("\n", $rows))['shop'], 'id');

    expect($listed($replacement, $replaced, $sibling))->toBe(['852626bed5fc', '5d1f0c9b7a34'])
        ->and($listed($replacement, $sibling))->toBe(['aaa7c38def92', '5d1f0c9b7a34']);
});

test('the container that prepares node_modules and ends does not leave its project partially running', function () {
    $listing = implode("\n", [
        json_encode(['ID' => 'c1', 'ComposeProject' => 'shop', 'ComposeService' => 'vite', 'State' => 'running', 'OneOff' => 'False']),
        json_encode(['ID' => 'c2', 'ComposeProject' => 'shop', 'ComposeService' => 'dockyard-node-modules', 'State' => 'exited', 'OneOff' => 'False']),
    ]);
    $this->fakeDocker(results: [$this->dockerCommand("'ps' '-a'*") => Process::result($listing)]);

    expect(app(Docker::class)->statusOf('shop')->state)->toBe(RunState::Running);

    app(Docker::class)->composeDown('shop', null, 10);
    Process::assertRan(fn (PendingProcess $process) => ((array) $process->command)[1] === 'rm' && in_array('c2', (array) $process->command, true));
});

test('a project that only runs a tool is stopped', function () {
    $listing = json_encode(['ID' => 'c2', 'ComposeProject' => 'shop', 'ComposeService' => 'pint', 'State' => 'running', 'OneOff' => 'True']);

    expect(app(Docker::class)->containersFromListing($listing))->toBe([]);
});

test('going down still removes the one-off containers left behind', function () {
    $this->fakeDocker(results: [
        $this->dockerCommand("'ps' '-a'*") => Process::result(implode("\n", [
            json_encode(['ID' => 'c1', 'ComposeProject' => 'shop', 'ComposeService' => 'web', 'State' => 'exited', 'OneOff' => 'False']),
            json_encode(['ID' => 'c2', 'ComposeProject' => 'shop', 'ComposeService' => 'pint', 'State' => 'exited', 'OneOff' => 'True']),
        ])),
    ]);

    app(Docker::class)->composeDown('shop', null, 10);

    Process::assertRan(fn (PendingProcess $process) => ((array) $process->command)[1] === 'rm' && in_array('c1', (array) $process->command, true) && in_array('c2', (array) $process->command, true));
});
