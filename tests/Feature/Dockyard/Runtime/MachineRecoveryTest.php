<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Runtime\MachineRecovery;
use App\Dockyard\Settings;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->useDockyardMachine();
    $this->fakeMachineAndOperations();
});

describe('a drop', function () {
    test('is Docker stopping with the dockyard machine in use and nothing asking for it', function () {
        expect(app(MachineRecovery::class)->isDrop())->toBeTrue();
    });

    test('is not one with your own docker', function () {
        app(Settings::class)->forgetMachine();

        expect(app(MachineRecovery::class)->isDrop())->toBeFalse();
    });

    test('is not one when the machine was stopped on purpose', function () {
        app(Paths::class)->ensure();
        touch(app(Paths::class)->machineStopped());

        expect(app(MachineRecovery::class)->isDrop())->toBeFalse();
    });

    test('is not one while an operation that stops or starts the machine runs', function (Closure $key) {
        $this->startOperation($key());

        expect(app(MachineRecovery::class)->isDrop())->toBeFalse();
    })->with([
        'the machine' => [fn () => OperationKey::runtime()],
        'a teardown' => [fn () => OperationKey::teardown()],
        'the launch' => [fn () => OperationKey::launch()],
        'an installation' => [fn () => OperationKey::setup()],
    ]);
});

describe('recovering', function () {
    test('starts the machine and then the router, the add-ons and the projects that were running, and nothing else', function () {
        $this->linked('shop');
        $this->linked('blog');
        $mysql = app(Dockyard::class)->createAddon(AddonType::MySql, 'MySQL', ports: []);
        app(Dockyard::class)->createAddon(AddonType::Redis, 'Redis', ports: []);
        $this->publishDockerStatus(['dockyard' => ['caddy' => 'running'], 'shop' => ['web' => 'running'], $mysql->composeProjectName() => ['mysql' => 'running'], 'blog' => ['web' => 'exited']]);
        $this->publishDockerStatus(available: false);
        $launched = $this->fakeMachineAndOperations();

        app(MachineRecovery::class)->recover();

        Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, 1, 2) === ['start', 'dockyard']);
        expect($launched->getArrayCopy())->toBe(['router', "addon:{$mysql->key}", 'project:shop']);
    });

    test('starts again a project with a numeric name', function () {
        $this->linked('2024');
        $this->publishDockerStatus(['2024' => ['web' => 'running']]);
        $this->publishDockerStatus(available: false);
        $launched = $this->fakeMachineAndOperations();

        app(MachineRecovery::class)->recover();

        expect($launched->getArrayCopy())->toBe(['project:2024']);
    });

    test('says what did not start again', function () {
        $this->linked('shop');
        $this->publishDockerStatus(['shop' => ['web' => 'running']]);
        $this->fakeMachineAndOperations(failing: ['project:shop']);

        expect(fn () => app(MachineRecovery::class)->recover())->toThrow(DockyardException::class, 'Could not start shop.');
    });
});
