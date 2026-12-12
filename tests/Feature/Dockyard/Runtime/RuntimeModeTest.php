<?php

use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\MachineRecovery;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Settings;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

test('without a choice dockyard uses the user\'s docker', function () {
    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External)
        ->and(app(Dockyard::class)->runtimeMode())->toBe(RuntimeMode::External);
});

test('the settings form cannot change the mode nor the machine', function () {
    app(Settings::class)->update(['runtime' => 'managed', 'machine' => ['cpu' => 64], 'http_port' => 8080]);

    $settings = app(Settings::class);
    expect($settings->runtimeMode())->toBe(RuntimeMode::External)
        ->and($settings->machineResources())->toBeNull()
        ->and($settings->httpPort())->toBe(8080);
});

test('in managed mode every docker command goes to the machine\'s socket, with dockyard\'s own config', function () {
    $this->useDockyardMachine();
    $this->fakeDocker();

    app(Docker::class)->available();

    $paths = app(Paths::class);
    Process::assertRan(fn (PendingProcess $p) => $p->environment['DOCKER_HOST'] === 'unix://'.$paths->machineSocket('dockyard')
        && $p->environment['DOCKER_CONFIG'] === $paths->dockerConfig()
        && $p->environment['DOCKER_CONTEXT'] === false);
});

test('in external mode docker reaches the user\'s engine as the user configured it', function () {
    $this->fakeDocker();

    app(Docker::class)->available();

    Process::assertDidntRun(fn (PendingProcess $p) => array_key_exists('DOCKER_HOST', $p->environment));
});

test('a project outside the folders the machine shares does not start', function () {
    $this->fakeDocker();
    $project = $this->linked('shop');
    app(Settings::class)->useMachine(new Resources(4, 4, 100), ['/Users/jane']);

    expect(fn () => app(Dockyard::class)->start('shop'))
        ->toThrow(DockyardException::class, "Docker cannot see {$project->path}: it is not among the folders its engine shares");

    $this->assertComposeDidntRun('shop');
});

test('a project inside the folders the machine shares starts', function () {
    $this->fakeDocker(results: $this->certificateTools());
    $project = $this->linked('shop');
    app(Settings::class)->useMachine(new Resources(4, 4, 100), [dirname($project->path)]);

    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
});

test('stopping the machine stops the projects and the router first, and then the machine', function () {
    $this->useDockyardMachine();
    $this->fakeDocker();
    $this->linked('shop');
    $order = [];
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
        "*'-p' 'shop' 'down'*" => function () use (&$order) {
            $order[] = 'shop';

            return Process::result();
        },
        "*'-p' 'dockyard'*'down'*" => function () use (&$order) {
            $order[] = 'router';

            return Process::result();
        },
        "*'stop' 'dockyard'*" => function () use (&$order) {
            $order[] = 'machine';

            return Process::result();
        },
    ]);

    app(Dockyard::class)->stopMachine();

    expect($order)->toBe(['shop', 'router', 'machine'])
        ->and(app(Dockyard::class)->isMachineStoppedOnPurpose())->toBeTrue();
});

test('there is no machine to stop with the user\'s docker', function () {
    expect(fn () => app(Dockyard::class)->stopMachine())
        ->toThrow(DockyardException::class, 'Dockyard uses your own Docker: there is no Dockyard machine.');
});

test('there is nothing to delete when no machine was created', function () {
    $this->fakeColimaAndDocker();

    expect(fn () => app(Dockyard::class)->deleteMachine())
        ->toThrow(DockyardException::class, 'There is no Dockyard machine.');
});

describe('changing the machine', function () {
    test('stops what runs on it and starts it again after, also when the new values fail', function (bool $fails) {
        $this->simulateMac();
        $this->useDockyardMachine();
        $this->fakeDocker();
        $this->linked('shop');
        $this->mock(MachineRecovery::class)->expects('startAgain')->with(Mockery::on(fn (array $running) => in_array('shop', $running, true)));
        app()->forgetInstance(Dockyard::class);
        $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
            $this->colimaCommand("'list' '--json'*") => Process::result(json_encode(['name' => 'dockyard', 'status' => 'Running', 'cpus' => 4, 'memory' => 4 * 1024 ** 3, 'disk' => 100 * 1024 ** 3])."\n"),
            "*'start' 'dockyard'*'--cpus' '6'*" => Process::result(exitCode: $fails ? 1 : 0),
        ]);

        $change = fn () => app(Dockyard::class)->configureMachine(new Resources(6, 4, 100), []);

        $fails ? expect($change)->toThrow(DockyardException::class) : $change();

        $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '5']);
        expect(app(Settings::class)->machineResources()->cpus)->toBe($fails ? 4 : 6);
    })->with(['the new values work' => false, 'they do not' => true]);

    test('starts again a project with a numeric name that was running', function () {
        $this->simulateMac();
        $this->useDockyardMachine();
        $this->fakeDocker();
        $this->linked('2024');
        $this->mock(MachineRecovery::class)->expects('startAgain')->with(Mockery::on(fn (array $running) => in_array('2024', $running, true)));
        app()->forgetInstance(Dockyard::class);
        $this->fakeDocker(containers: ['2024' => ['web' => 'running']], results: [
            $this->colimaCommand("'list' '--json'*") => Process::result(json_encode(['name' => 'dockyard', 'status' => 'Running', 'cpus' => 4, 'memory' => 4 * 1024 ** 3, 'disk' => 100 * 1024 ** 3])."\n"),
        ]);

        app(Dockyard::class)->configureMachine(new Resources(6, 4, 100), []);
    });

    test('a folder it cannot share is refused before anything stops', function () {
        $this->simulateMac();
        $this->useDockyardMachine();
        $this->fakeDocker();
        $this->linked('shop');
        $this->mock(MachineRecovery::class)->shouldNotReceive('startAgain');
        app()->forgetInstance(Dockyard::class);
        $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
            $this->colimaCommand("'list' '--json'*") => Process::result(json_encode(['name' => 'dockyard', 'status' => 'Running', 'cpus' => 4, 'memory' => 4 * 1024 ** 3, 'disk' => 100 * 1024 ** 3])."\n"),
        ]);

        expect(fn () => app(Dockyard::class)->configureMachine(new Resources(6, 4, 100), ['Projects']))
            ->toThrow(DockyardException::class, 'it must be the full path of a folder that exists');

        Process::assertDidntRun(fn (PendingProcess $process): bool => in_array('down', (array) $process->command, true));
        $this->assertColimaDidntRun(['stop']);
    });
});

describe('changing the mode', function () {
    test('leaving the dockyard machine stops what runs on it and the machine, and then saves the mode', function () {
        $this->useDockyardMachine();
        $this->fakeDocker();
        $this->linked('shop');
        $order = [];
        $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
            $this->colimaCommand("'list' '--json'*") => Process::result(json_encode(['name' => 'dockyard', 'status' => 'Running'])."\n"),
            "*'-p' 'shop' 'down'*" => function () use (&$order) {
                $order[] = 'shop';

                return Process::result();
            },
            "*'stop' 'dockyard'*" => function () use (&$order) {
                $order[] = 'machine';

                return Process::result();
            },
        ]);

        app(Dockyard::class)->useRuntimeMode(RuntimeMode::External);

        expect($order)->toBe(['shop', 'machine'])
            ->and(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External)
            ->and(app(Settings::class)->machineResources())->not->toBeNull();
    });

    test('keeps the mode when the machine does not stop', function () {
        $this->useDockyardMachine();
        $this->fakeDocker(results: [
            $this->colimaCommand("'list' '--json'*") => Process::result(json_encode(['name' => 'dockyard', 'status' => 'Running'])."\n"),
            "*'stop' 'dockyard'*" => Process::result(exitCode: 1),
        ]);

        expect(fn () => app(Dockyard::class)->useRuntimeMode(RuntimeMode::External))->toThrow(DockyardException::class);

        expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::Managed);
    });

    test('to a dockyard machine left created starts it and then saves the mode', function () {
        $this->useDockyardMachine();
        app(Settings::class)->useRuntime(RuntimeMode::External);
        $this->fakeColimaAndDocker('Stopped');

        app(Dockyard::class)->useRuntimeMode(RuntimeMode::Managed);

        Process::assertRan(fn (PendingProcess $p) => str_ends_with((string) ((array) $p->command)[0], '/colima') && (((array) $p->command)[1] ?? '') === 'start');
        expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::Managed);
    });

    test('to a dockyard machine that was never created is refused: the assistant creates it', function () {
        $this->fakeColimaAndDocker();

        expect(fn () => app(Dockyard::class)->useRuntimeMode(RuntimeMode::Managed))
            ->toThrow(DockyardException::class, 'The setup assistant creates it.');

        expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External);
    });
});
