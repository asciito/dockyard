<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\MachineState;
use App\Dockyard\Runtime\ManagedColima;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Settings;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->simulateMac();
});

test('creating the machine passes the fixed options, the resources and the shared folders', function () {
    $this->fakeDocker(results: $this->colimaMachine());

    app(ManagedColima::class)->create(new Resources(4, 6, 120));

    Process::assertRan(fn (PendingProcess $p) => $p->command === [
        $this->colimaBinary, 'start', 'dockyard',
        '--runtime', 'docker',
        '--arch', 'aarch64',
        '--cpus', '4',
        '--memory', '6',
        '--disk', '120',
        '--activate=false',
        '--ssh-config=false',
        '--vm-type', 'vz', '--mount-type', 'virtiofs',
        '--mount', HomeDirectory::user().':w',
        '--mount', app(Paths::class)->home().':w',
        '--vz-rosetta',
    ]);
});

test('creating the machine saves the mode and the machine', function () {
    $this->fakeDocker(results: $this->colimaMachine());

    app(ManagedColima::class)->create(new Resources(4, 6, 120));

    $settings = app(Settings::class);
    expect($settings->runtimeMode())->toBe(RuntimeMode::Managed)
        ->and($settings->machineResources())->toEqual(new Resources(4, 6, 120))
        ->and($settings->machineMounts())->toBe([HomeDirectory::user(), app(Paths::class)->home()]);
});

test('every colima command carries the machine state folders and the homebrew path', function () {
    $this->fakeDocker(results: $this->colimaMachine());

    app(ManagedColima::class)->create(new Resources(4, 4, 100));

    $paths = app(Paths::class);
    Process::assertRan(fn (PendingProcess $p) => $this->isColimaRun($p, ['list'])
        && $p->environment['COLIMA_HOME'] === $paths->colimaHome()
        && $p->environment['LIMA_HOME'] === $paths->limaHome()
        && $p->environment['DOCKER_CONFIG'] === $paths->dockerConfig()
        && $p->environment['DOCKER_HOST'] === false
        && str_starts_with($p->environment['PATH'], '/opt/homebrew/bin:'));
    Process::assertDidntRun(fn (PendingProcess $p) => str_ends_with((string) ((array) $p->command)[0], '/colima')
        && ($p->environment['COLIMA_HOME'] ?? null) !== $paths->colimaHome());
});

test('the docker config of the machine tells docker where homebrew keeps its plugins', function () {
    $this->fakeDocker(results: $this->colimaMachine());

    app(ManagedColima::class)->create(new Resources(4, 4, 100));

    expect(JsonFile::read(app(Paths::class)->dockerConfigFile())['cliPluginsExtraDirs'])
        ->toBe(['/opt/homebrew/lib/docker/cli-plugins']);
});

test('rosetta is not used when macOS does not have it installed', function () {
    $this->simulateMac(rosetta: false);
    $this->fakeDocker(results: $this->colimaMachine());

    app(ManagedColima::class)->create(new Resources(4, 4, 100));

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('--vz-rosetta', (array) $p->command, true));
});

test('a machine that fails to be created saves nothing and leaves nothing behind', function () {
    $this->fakeDocker(results: [$this->colimaCommand("'start' 'dockyard'*") => Process::result(errorOutput: 'vz: not enough memory', exitCode: 1)] + $this->colimaMachine());

    expect(fn () => app(ManagedColima::class)->create(new Resources(4, 4, 100)))
        ->toThrow(DockyardException::class, "Colima could not create the Dockyard machine:\nvz: not enough memory");

    $this->assertColimaRan(['delete', 'dockyard', '--force', '--data']);
    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External)
        ->and(app(Settings::class)->machineResources())->toBeNull();
});

test('a machine colima does not say anything about is neither created nor deleted', function () {
    $this->fakeDocker(results: [
        $this->colimaCommand("'list'*") => Process::result(errorOutput: 'limactl: timed out', exitCode: 1),
        $this->colimaCommand("'start' 'dockyard'*") => Process::result(errorOutput: 'vz: disk in use', exitCode: 1),
    ]);

    expect(fn () => app(ManagedColima::class)->create(new Resources(4, 4, 100)))
        ->toThrow(DockyardException::class, 'Colima did not answer');

    $this->assertColimaDidntRun(['start']);
    $this->assertColimaDidntRun(['delete']);
    expect(app(Settings::class)->machineResources())->toBeNull();
});

test('a machine whose creation times out is deleted and saves nothing', function () {
    $this->fakeDocker(results: [$this->colimaCommand("'start' 'dockyard'*") => $this->timesOut()] + $this->colimaMachine());

    expect(fn () => app(ManagedColima::class)->create(new Resources(4, 4, 100)))
        ->toThrow(DockyardException::class, 'did not finish within 1800 seconds');

    $this->assertColimaRan(['delete', 'dockyard', '--force', '--data']);
    expect(app(Settings::class)->machineResources())->toBeNull();
});

test('a colima command that times out names colima, in both languages', function () {
    $this->fakeDocker(results: [$this->colimaCommand("'start' 'dockyard'*") => $this->timesOut()] + $this->colimaMachine());

    try {
        app(ManagedColima::class)->create(new Resources(4, 4, 100));
        $this->fail('The creation did not time out.');
    } catch (DockyardException $exception) {
        expect($exception->getMessage())->toEndWith('did not finish within 1800 seconds. Is Colima responding?');

        app()->setLocale('es');
        expect($exception->localized())->toEndWith('no terminó en 1800 segundos. ¿Responde Colima?');
    }
});

test('a machine colima times out listing is neither created nor deleted', function () {
    $this->fakeDocker(results: [$this->colimaCommand("'list'*") => $this->timesOut()]);

    expect(fn () => app(ManagedColima::class)->create(new Resources(4, 4, 100)))
        ->toThrow(DockyardException::class, 'Colima did not answer');

    $this->assertColimaDidntRun(['start']);
    $this->assertColimaDidntRun(['delete']);
});

test('resources that do not fit this Mac are refused before colima runs', function () {
    $this->fakeDocker(results: $this->colimaMachine());

    expect(fn () => app(ManagedColima::class)->create(new Resources(32, 4, 100)))
        ->toThrow(DockyardException::class, 'The CPUs of the Dockyard machine must be between 2 and 8 on this Mac.');

    $this->assertColimaDidntRun(['start']);
});

test('a machine that exists is not created again', function () {
    $this->fakeDocker(results: $this->colimaMachine('Stopped'));

    expect(fn () => app(ManagedColima::class)->create(new Resources(4, 4, 100)))
        ->toThrow(DockyardException::class, 'The Dockyard machine already exists.');
});

test('starting uses the values saved in config.json and clears the mark of a stop', function () {
    $this->useDockyardMachine(new Resources(6, 8, 150));
    PrivateFile::create(app(Paths::class)->machineStopped());
    $this->fakeDocker(results: $this->colimaMachine('Stopped'));

    app(ManagedColima::class)->start();

    $this->assertMachineStartedWith(new Resources(6, 8, 150));
    expect(app(Paths::class)->machineStopped())->not->toBeFile();
});

test('starting a machine deleted outside Dockyard fails at once', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: $this->colimaMachine());

    expect(fn () => app(ManagedColima::class)->start())
        ->toThrow(DockyardException::class, 'The Dockyard machine no longer exists: it was deleted outside Dockyard.');

    $this->assertColimaDidntRun(['start']);
});

test('a machine that was never created does not start', function () {
    $this->fakeDocker(results: $this->colimaMachine());

    expect(fn () => app(ManagedColima::class)->start())
        ->toThrow(DockyardException::class, 'The Dockyard machine has not been created.');
});

test('stopping leaves the mark that it was on purpose', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: $this->colimaMachine('Running'));

    app(ManagedColima::class)->stop();

    $this->assertColimaRan(['stop', 'dockyard']);
    expect(app(ManagedColima::class)->isStoppedOnPurpose())->toBeTrue();
});

test('deleting the machine goes back to the user\'s docker', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: $this->colimaMachine('Stopped'));

    app(ManagedColima::class)->delete();

    $this->assertColimaRan(['delete', 'dockyard', '--force', '--data']);
    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External)
        ->and(app(Settings::class)->machineResources())->toBeNull();
});

test('the status is what colima lists for the dockyard profile', function () {
    $this->fakeDocker(results: $this->colimaMachine('Running'));

    $status = app(ManagedColima::class)->status();

    expect($status->state)->toBe(MachineState::Running)
        ->and($status->resources)->toEqual(new Resources(4, 4, 100))
        ->and($status->arch)->toBe('aarch64');
});

test('the status says whether the machine is missing or colima did not answer', function (array $results, MachineState $state) {
    $this->fakeDocker(results: $results);

    expect(app(ManagedColima::class)->status()->state)->toBe($state);
})->with([
    'no machine' => [fn () => [test()->colimaCommand("'list'*") => Process::result('')], MachineState::Missing],
    'colima fails' => [fn () => [test()->colimaCommand("'list'*") => Process::result(exitCode: 1)], MachineState::Unknown],
]);

test('the status is unknown when colima does not answer in time', function () {
    $this->fakeDocker(results: [$this->colimaCommand("'list'*") => $this->timesOut()]);

    expect(app(ManagedColima::class)->status()->state)->toBe(MachineState::Unknown);
});

test('without colima installed the status is unknown', function () {
    config(['dockyard.machine.colima_binary' => null, 'dockyard.search_paths' => []]);
    app()->forgetInstance(ManagedColima::class);

    expect(app(ManagedColima::class)->status()->state)->toBe(MachineState::Unknown);
});

describe('changing the machine', function () {
    test('restarts it with the new values and the fixed folders, and saves them', function () {
        $this->useDockyardMachine();
        $projects = dirname($this->home).'/Projects';
        File::ensureDirectoryExists($projects);
        $this->fakeDocker(results: $this->colimaMachine('Running'));

        app(ManagedColima::class)->reconfigure(new Resources(6, 8, 150), [$projects]);

        $this->assertColimaRan(['stop', 'dockyard']);
        $this->assertMachineStartedWith(new Resources(6, 8, 150), [$projects, HomeDirectory::user()]);
        expect(app(Settings::class)->machineResources())->toEqual(new Resources(6, 8, 150))
            ->and(app(ManagedColima::class)->sharedFolders())->toContain($projects, HomeDirectory::user())
            ->and(app(ManagedColima::class)->isStoppedOnPurpose())->toBeFalse();
    });

    test('that does not start goes back to the previous values and saves nothing', function () {
        $this->useDockyardMachine();
        $config = file_get_contents(app(Paths::class)->config());
        $this->fakeDocker(results: [$this->colimaCommand("*'--cpus' '6'*") => Process::result(errorOutput: 'vz: not enough memory', exitCode: 1)] + $this->colimaMachine('Running'));

        expect(fn () => app(ManagedColima::class)->reconfigure(new Resources(6, 8, 150), []))
            ->toThrow(DockyardException::class, 'back on the previous ones');

        $this->assertMachineStartedWith(new Resources(4, 4, 100));
        expect(file_get_contents(app(Paths::class)->config()))->toBe($config);
    });

    test('that times out starting goes back to the previous values and is not left marked as stopped', function () {
        $this->useDockyardMachine();
        $config = file_get_contents(app(Paths::class)->config());
        $this->fakeDocker(results: [$this->colimaCommand("*'--cpus' '6'*") => $this->timesOut()] + $this->colimaMachine('Running'));

        expect(fn () => app(ManagedColima::class)->reconfigure(new Resources(6, 8, 150), []))
            ->toThrow(DockyardException::class, 'did not start with the new values, so it is back on the previous ones. `colima start dockyard');

        $this->assertMachineStartedWith(new Resources(4, 4, 100));
        expect(file_get_contents(app(Paths::class)->config()))->toBe($config)
            ->and(app(ManagedColima::class)->isStoppedOnPurpose())->toBeFalse();
    });

    test('whose previous values do not start either says it is stopped', function (mixed $previousStart) {
        $this->useDockyardMachine();
        $this->fakeDocker(results: [
            $this->colimaCommand("*'--cpus' '6'*") => Process::result(errorOutput: 'vz: not enough memory', exitCode: 1),
            $this->colimaCommand("*'--cpus' '4'*") => $previousStart,
        ] + $this->colimaMachine('Running'));

        expect(fn () => app(ManagedColima::class)->reconfigure(new Resources(6, 8, 150), []))
            ->toThrow(DockyardException::class, "Colima could not start the Dockyard machine with the new values, nor again with the previous ones, so it is stopped:\nvz: not enough memory");
    })->with([
        'it fails' => [fn () => Process::result(errorOutput: 'vz: disk in use', exitCode: 1)],
        'it times out' => [fn () => test()->timesOut()],
    ]);

    test('that times out and whose previous values do not start either says it is stopped', function () {
        $this->useDockyardMachine();
        $this->fakeDocker(results: [
            $this->colimaCommand("*'--cpus' '6'*") => $this->timesOut(),
            $this->colimaCommand("*'--cpus' '4'*") => Process::result(errorOutput: 'vz: disk in use', exitCode: 1),
        ] + $this->colimaMachine('Running'));

        expect(fn () => app(ManagedColima::class)->reconfigure(new Resources(6, 8, 150), []))
            ->toThrow(DockyardException::class, 'did not start with the new values, nor again with the previous ones, so it is stopped. `colima start dockyard');
    });

    test('folders it cannot share are refused before it stops', function (string $folder) {
        $this->useDockyardMachine();
        $this->fakeDocker(results: $this->colimaMachine('Running'));

        expect(fn () => app(ManagedColima::class)->reconfigure(new Resources(6, 8, 150), [$folder]))
            ->toThrow(DockyardException::class, 'it must be the full path of a folder that exists');

        $this->assertColimaDidntRun(['stop']);
        $this->assertColimaDidntRun(['start']);
    })->with([
        'a relative path' => [fn () => 'Projects'],
        'a folder that does not exist' => [fn () => dirname($this->home).'/missing'],
        'a file' => [fn () => tap(dirname($this->home).'/notes.txt', fn (string $file) => file_put_contents($file, ''))],
        'a folder with a colon' => [fn () => tap(dirname($this->home).'/a:b', File::ensureDirectoryExists(...))],
    ]);

    test('a folder it already shares is not refused when it is gone, a new one that is missing still is', function () {
        $gone = dirname($this->home).'/unplugged';
        app(Settings::class)->useMachine(new Resources(4, 4, 100), [HomeDirectory::user(), $gone]);
        $this->fakeDocker(results: $this->colimaMachine('Running'));

        app(ManagedColima::class)->reconfigure(new Resources(6, 8, 150), [$gone]);

        expect(app(Settings::class)->machineResources()->cpus)->toBe(6);
        expect(fn () => app(ManagedColima::class)->reconfigure(new Resources(6, 8, 150), [$gone, dirname($this->home).'/missing']))
            ->toThrow(DockyardException::class, 'it must be the full path of a folder that exists');
    });

    test('values that do not fit, or a smaller disk, are refused before it stops', function (Resources $resources) {
        $this->useDockyardMachine();
        $this->fakeDocker(results: $this->colimaMachine('Running'));

        expect(fn () => app(ManagedColima::class)->reconfigure($resources, []))->toThrow(DockyardException::class);

        $this->assertColimaDidntRun(['stop']);
    })->with([
        'too much memory' => [new Resources(4, 64, 100)],
        'a smaller disk' => [new Resources(4, 4, 80)],
    ]);
});
