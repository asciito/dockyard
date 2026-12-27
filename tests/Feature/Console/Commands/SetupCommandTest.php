<?php

use App\Dockyard\Host\Homebrew;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Settings;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->simulateMac();
});

test('it refuses a mode it does not know', function (?string $mode) {
    $this->fakeDocker();

    $this->artisan('dockyard:setup', array_filter(['--mode' => $mode]))
        ->expectsOutputToContain('--mode must be external or managed.')
        ->assertFailed();

    Process::assertNothingRan();
})->with([null, 'docker']);

test('with your docker it installs mkcert and leaves the mode alone', function () {
    installHomebrew($this->homebrewPrefix);
    $this->fakeDocker(results: ["'{$this->homebrewPrefix}/bin/brew' *" => Process::result()]);

    $this->artisan('dockyard:setup', ['--mode' => 'external', '--operation' => 'setup'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$this->homebrewPrefix.'/bin/brew', 'install', 'mkcert', 'nss']);
    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External)
        ->and(app(Operations::class)->state(OperationKey::setup())->successful)->toBeTrue();
});

test('it installs the tunnels asked for last', function () {
    installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
    $this->fakeDocker(results: ["'{$this->homebrewPrefix}/bin/brew' *" => Process::result()]);

    $this->artisan('dockyard:setup', ['--mode' => 'external', '--tunnel' => ['cloudflare', 'ngrok']])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$this->homebrewPrefix.'/bin/brew', 'install', 'cloudflared', 'ngrok']);
});

test('it refuses a tunnel it does not know', function () {
    $this->artisan('dockyard:setup', ['--mode' => 'external', '--tunnel' => ['other']])
        ->expectsOutputToContain('--tunnel must be cloudflare or ngrok.')
        ->assertFailed();

    Process::assertNothingRan();
});

test('it publishes the step it is on in the operation while it runs', function () {
    installHomebrew($this->homebrewPrefix);
    // Running as the app launched it, before the command claims it.
    JsonFile::write(app(Paths::class)->operation('setup'), OperationState::started(OperationLabel::InstallingTools, null)->toArray());
    $published = new ArrayObject;
    $this->fakeDocker(results: ["'{$this->homebrewPrefix}/bin/brew' *" => function () use ($published) {
        $published->append(app(Operations::class)->state(OperationKey::setup())->step?->english());

        return Process::result();
    }]);

    $this->artisan('dockyard:setup', ['--mode' => 'external', '--operation' => 'setup'])->assertSuccessful();

    expect($published->getArrayCopy())->toBe(['Step 1 of 1: Install with Homebrew: mkcert, nss.']);
});

test('with your docker it refuses resources for a machine', function () {
    $this->fakeDocker();

    $this->artisan('dockyard:setup', ['--mode' => 'external', '--memory' => '8'])
        ->expectsOutputToContain('--cpus, --memory and --disk are only for the Dockyard machine (--mode=managed).')
        ->assertFailed();
});

test('with the dockyard machine it creates it last, with the resources given and the proposal for the rest', function () {
    installHomebrew($this->homebrewPrefix, Homebrew::FORMULAE);
    $this->fakeDocker(results: [$this->colimaCommand("'list'*") => Process::result('')]);

    $this->artisan('dockyard:setup', ['--mode' => 'managed', '--memory' => '6'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, 1, 2) === ['start', 'dockyard']
        && array_slice((array) $p->command, 7, 6) === ['--cpus', '4', '--memory', '6', '--disk', '100']);
    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::Managed);
});

test('a failure is reported to the operation with its reason', function () {
    installHomebrew($this->homebrewPrefix);
    $this->fakeDocker(results: ["'{$this->homebrewPrefix}/bin/brew' *" => Process::result(errorOutput: 'Error: no network', exitCode: 1)]);

    $this->artisan('dockyard:setup', ['--mode' => 'external', '--operation' => 'setup'])
        ->expectsOutputToContain('Homebrew could not install mkcert, nss')
        ->assertFailed();

    expect(app(Operations::class)->state(OperationKey::setup())->failed())->toBeTrue();
});

describe('updating the tools', function () {
    test('updates only the formulae dockyard installed', function () {
        $this->fakeDocker(results: ["'{$this->homebrewPrefix}/bin/brew' *" => Process::result()]);
        installHomebrew($this->homebrewPrefix, ['docker', 'mkcert', 'nss']);
        JsonFile::write(app(Paths::class)->homebrewFormulae(), ['formulae' => ['mkcert', 'nss']]);

        $this->artisan('dockyard:setup', ['--upgrade' => true])
            ->expectsOutputToContain('Dockyard\'s tools are up to date.')
            ->assertSuccessful();

        Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, 1) === ['upgrade', 'mkcert', 'nss']);
    });

    test('with none of its own there is nothing to update', function () {
        $this->fakeDocker();
        installHomebrew($this->homebrewPrefix, ['docker']);

        $this->artisan('dockyard:setup', ['--upgrade' => true])
            ->expectsOutputToContain('there is nothing of its own to update')
            ->assertFailed();

        Process::assertNothingRan();
    });

    test('with colima under the running dockyard machine it restarts the machine around the update', function (bool $fails) {
        $this->useDockyardMachine();
        installHomebrew($this->homebrewPrefix, ['colima', 'mkcert']);
        JsonFile::write(app(Paths::class)->homebrewFormulae(), ['formulae' => ['colima', 'mkcert']]);
        $order = [];
        $step = function (string $name, int $exitCode = 0) use (&$order): Closure {
            return function () use (&$order, $name, $exitCode) {
                $order[] = $name;

                return Process::result(exitCode: $exitCode);
            };
        };
        $this->fakeColimaAndDocker('Running', [
            "*'stop' 'dockyard'*" => $step('stop'),
            "*'upgrade'*" => $step('upgrade', $fails ? 1 : 0),
            "*'start' 'dockyard'*" => $step('start'),
        ]);

        $this->artisan('dockyard:setup', ['--upgrade' => true])->assertExitCode($fails ? 1 : 0);

        expect($order)->toBe(['stop', 'upgrade', 'start']);
    })->with(['it works' => false, 'it fails' => true]);
});
