<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Settings;
use App\Dockyard\Support\HomeDirectory;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->simulateMac();
});

test('the status of the user\'s docker says the mode and nothing of a machine', function () {
    $this->fakeDocker();

    $this->artisan('dockyard:runtime')
        ->expectsOutputToContain('external (your own Docker)')
        ->doesntExpectOutputToContain('Machine')
        ->assertSuccessful();

    Process::assertDidntRun(fn (PendingProcess $p) => str_ends_with((string) ((array) $p->command)[0], '/colima'));
});

test('the status of the dockyard machine says its state and resources', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: [$this->colimaCommand("'list' '--json'*") => Process::result(json_encode([
        'name' => 'dockyard', 'status' => 'Running', 'cpus' => 4, 'memory' => 4 * 1024 ** 3, 'disk' => 100 * 1024 ** 3,
    ]))]);

    $this->artisan('dockyard:runtime', ['action' => 'status'])
        ->expectsOutputToContain('managed (the Dockyard machine)')
        ->expectsOutputToContain('running')
        ->expectsOutputToContain('100 GB')
        ->assertSuccessful();
});

test('create takes the resources from its options and the rest from the proposal', function () {
    $this->fakeDocker(results: [$this->colimaCommand("'list'*") => Process::result('')]);

    $this->artisan('dockyard:runtime', ['action' => 'create', '--cpus' => '6', '--operation' => 'runtime'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, 7, 6) === ['--cpus', '6', '--memory', '4', '--disk', '100']);
    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::Managed)
        ->and(app(Operations::class)->state(OperationKey::runtime())->successful)->toBeTrue();
});

test('create refuses an option that is not a whole number', function () {
    $this->fakeDocker();

    $this->artisan('dockyard:runtime', ['action' => 'create', '--memory' => '4.5'])
        ->expectsOutputToContain('--memory must be a whole number.')
        ->assertFailed();
});

test('create refuses more than this Mac has, with the reason', function () {
    $this->fakeDocker(results: [$this->colimaCommand("'list'*") => Process::result('')]);

    $this->artisan('dockyard:runtime', ['action' => 'create', '--memory' => '16'])
        ->expectsOutputToContain('The memory (GB) of the Dockyard machine must be between 2 and 14 on this Mac.')
        ->assertFailed();

    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External);
});

test('an unknown action fails and lists the actions', function () {
    $this->artisan('dockyard:runtime', ['action' => 'resize'])
        ->expectsOutputToContain('Unknown action. Use status, create, start, stop, restart, recover, configure, use or delete.')
        ->assertFailed();
});

test('the machine runs as the runtime operation of the app', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: [$this->colimaCommand("'list'*") => Process::result(json_encode(['name' => 'dockyard', 'status' => 'Stopped']))]);

    $this->artisan('dockyard:runtime', ['action' => 'start', '--operation' => 'runtime'])->assertSuccessful();

    expect(app(Operations::class)->state(OperationKey::runtime())->successful)->toBeTrue();
});

test('configure takes the missing resources from the machine and shares the folders given', function () {
    $this->useDockyardMachine();
    $this->fakeColimaAndDocker('Running');
    $projects = dirname($this->home).'/Projects';
    File::ensureDirectoryExists($projects);

    $this->artisan('dockyard:runtime', ['action' => 'configure', '--cpus' => '6', '--mount' => [$projects]])
        ->expectsOutputToContain('The Dockyard machine is running with the new values.')
        ->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => str_ends_with((string) ((array) $p->command)[0], '/colima')
        && array_slice((array) $p->command, 1, 2) === ['start', 'dockyard']
        && array_slice((array) $p->command, 7, 6) === ['--cpus', '6', '--memory', '4', '--disk', '100']
        && in_array($projects.':w', (array) $p->command, true));
});

test('configure without --mount keeps the folders the machine shares', function () {
    $projects = dirname($this->home).'/Projects';
    File::ensureDirectoryExists($projects);
    app(Settings::class)->useMachine(new Resources(4, 4, 100), [HomeDirectory::user(), $projects]);
    $this->fakeColimaAndDocker('Running');

    $this->artisan('dockyard:runtime', ['action' => 'configure', '--cpus' => '6'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, 1, 2) === ['start', 'dockyard']
        && in_array($projects.':w', (array) $p->command, true));
    expect(app(Settings::class)->machineMounts())->toContain($projects);
});

test('use changes the mode and refuses one it does not know', function () {
    $this->useDockyardMachine();
    $this->fakeColimaAndDocker('Running');

    $this->artisan('dockyard:runtime', ['action' => 'use', '--mode' => 'other'])
        ->expectsOutputToContain('--mode must be external or managed.')
        ->assertFailed();

    $this->artisan('dockyard:runtime', ['action' => 'use', '--mode' => 'external'])
        ->expectsOutputToContain('Dockyard uses your own Docker.')
        ->assertSuccessful();

    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External);
});

test('stop, restart and delete run the colima order of the machine and report it to the operation', function (string $action, array $colima, string $message) {
    $this->useDockyardMachine();
    $this->fakeDocker(results: $this->colimaMachine('Running'));

    $this->artisan('dockyard:runtime', ['action' => $action, '--operation' => 'runtime'])->assertSuccessful();

    $this->assertColimaRan($colima);
    expect(app(Operations::class)->state(OperationKey::runtime())->message?->english())->toBe($message);
})->with([
    'stop' => ['stop', ['stop', 'dockyard'], 'Dockyard machine stopped'],
    'restart' => ['restart', ['start', 'dockyard'], 'Dockyard machine restarted'],
    'delete' => ['delete', ['delete', 'dockyard', '--force', '--data'], 'Dockyard machine deleted'],
]);

test('stop leaves the mark that the machine was stopped on purpose', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: $this->colimaMachine('Running'));

    $this->artisan('dockyard:runtime', ['action' => 'stop'])->assertSuccessful();

    expect(app(Dockyard::class)->isMachineStoppedOnPurpose())->toBeTrue();
});

test('restart stops the machine and starts it again, in that order', function () {
    $this->useDockyardMachine();
    $order = [];
    $this->fakeDocker(results: $this->colimaMachine('Running') + [
        $this->colimaCommand("'stop' 'dockyard'*") => function () use (&$order) {
            $order[] = 'stop';

            return Process::result();
        },
        $this->colimaCommand("'start' 'dockyard'*") => function () use (&$order) {
            $order[] = 'start';

            return Process::result();
        },
    ]);

    $this->artisan('dockyard:runtime', ['action' => 'restart'])->assertSuccessful();

    expect($order)->toBe(['stop', 'start'])
        ->and(app(Dockyard::class)->isMachineStoppedOnPurpose())->toBeFalse();
});

test('delete goes back to the user\'s docker', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: $this->colimaMachine('Running'));

    $this->artisan('dockyard:runtime', ['action' => 'delete'])->assertSuccessful();

    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External)
        ->and(app(Settings::class)->machineResources())->toBeNull();
});

test('stop and restart fail with the user\'s docker, where there is no machine', function (string $action) {
    $this->fakeDocker();

    $this->artisan('dockyard:runtime', ['action' => $action])->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => str_ends_with((string) ((array) $p->command)[0], '/colima'));
})->with(['stop', 'restart']);

test('dockyard:runtime recover starts the machine again and reports it to the operation', function () {
    $this->useDockyardMachine();
    $this->fakeMachineAndOperations();

    $this->artisan('dockyard:runtime', ['action' => 'recover', '--operation' => 'runtime'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, 1, 2) === ['start', 'dockyard']);
    expect(app(Operations::class)->state(OperationKey::runtime())->successful)->toBeTrue();
});

test('runtime leaves the machine alone while the app works on it, and still shows its status', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: $this->colimaMachine('Running'));
    $this->startOperation(OperationKey::runtime());

    $this->artisan('dockyard:runtime', ['action' => 'stop'])
        ->expectsOutputToContain('Dockyard is already working on the Dockyard machine. Try again when it finishes.')
        ->assertFailed();
    $this->artisan('dockyard:runtime')->assertSuccessful();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('stop', (array) $p->command, true));
});
