<?php

use App\Dockyard\Environment\CheckFix;
use App\Dockyard\Environment\DependencyInstaller;
use App\Dockyard\Environment\InstallStep;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Homebrew;
use App\Dockyard\Runtime\ManagedColima;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Settings;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->brew = $this->homebrewPrefix.'/bin/brew';
    $this->simulateMac();
});

/**
 * Homebrew that installs what it is asked for, and Colima that has the
 * Dockyard machine in $machine (none: no machine yet). A brew or colima
 * command in $failing fails.
 *
 * @param  list<string>  $failing  `install`, `list` or `start`
 * @return ArrayObject<int, list<string>> each command run, up to its first two arguments
 */
function fakeHomebrewAndColima(?string $machine = null, array $failing = []): ArrayObject
{
    $ran = new ArrayObject;

    $listing = $machine === null ? '' : json_encode([
        'name' => 'dockyard', 'status' => $machine, 'cpus' => 4,
        'memory' => 4 * 1024 ** 3, 'disk' => 100 * 1024 ** 3,
    ])."\n";

    $answer = function (PendingProcess $process) use ($listing, $failing, $ran) {
        $command = (array) $process->command;
        $ran->append(array_slice($command, 0, 3));

        if ($command[0] === test()->brew && $command[1] === 'install') {
            if (in_array('install', $failing, true)) {
                return Process::result(errorOutput: 'Error: no network', exitCode: 1);
            }

            installHomebrew(test()->homebrewPrefix, array_slice($command, 2));
        }

        if ($command[0] === test()->colimaBinary && ($command[1] ?? null) === 'list') {
            return in_array('list', $failing, true) ? Process::result(errorOutput: 'limactl: timed out', exitCode: 1) : Process::result($listing);
        }

        if ($command[0] === test()->colimaBinary && ($command[1] ?? null) === 'start' && in_array('start', $failing, true)) {
            return Process::result(errorOutput: 'vz failed', exitCode: 1);
        }

        return Process::result();
    };

    test()->fakeDocker(results: [
        "'".test()->brew."' *" => $answer,
        test()->colimaCommand() => $answer,
        test()->dockerCommand() => $answer,
    ]);

    return $ran;
}

/**
 * What each step of $steps does and with what.
 *
 * @param  list<InstallStep>  $steps
 * @return list<array{string, list<string>}>
 */
function planOf(array $steps): array
{
    return array_map(fn (InstallStep $step) => [$step->action->value, $step->formulae], $steps);
}

function installer(): DependencyInstaller
{
    return app(DependencyInstaller::class);
}

describe('the plan', function () {
    test('with your docker installs homebrew and then mkcert', function () {
        fakeHomebrewAndColima();

        expect(planOf(installer()->plan(RuntimeMode::External)))->toBe([
            ['install-homebrew', []],
            ['install-formulae', ['mkcert', 'nss']],
        ]);
    });

    test('with your docker and homebrew installs only what is missing', function () {
        installHomebrew($this->homebrewPrefix, ['mkcert']);
        fakeHomebrewAndColima();

        expect(planOf(installer()->plan(RuntimeMode::External)))->toBe([['install-formulae', ['nss']]]);
    });

    test('updates the formulae older than dockyard needs', function () {
        installHomebrew($this->homebrewPrefix, ['nss']);
        File::ensureDirectoryExists("{$this->homebrewPrefix}/Cellar/mkcert/1.4.3");
        $ran = fakeHomebrewAndColima();

        $steps = installer()->plan(RuntimeMode::External);
        installer()->run($steps);

        expect(planOf($steps))->toBe([['upgrade-formulae', ['mkcert']]])
            ->and($ran->getArrayCopy())->toContain([$this->brew, 'upgrade', 'mkcert']);
    });

    test('with your docker and everything installed is empty, and it never asks colima', function () {
        installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
        fakeHomebrewAndColima();

        expect(installer()->plan(RuntimeMode::External))->toBe([]);
        Process::assertNothingRan();
    });

    test('with the dockyard machine installs its tools and ends creating it with the proposal', function () {
        installHomebrew($this->homebrewPrefix, ['docker']);
        fakeHomebrewAndColima();

        $steps = installer()->plan(RuntimeMode::Managed);

        expect(planOf($steps))->toBe([
            ['install-formulae', ['colima', 'docker-compose', 'docker-buildx', 'mkcert', 'nss']],
            ['create-machine', []],
        ])->and($steps[1]->resources)->toEqual(new Resources(4, 4, 100));
    });

    test('with the dockyard machine and no homebrew starts by installing it', function () {
        fakeHomebrewAndColima();

        expect(array_column(planOf(installer()->plan(RuntimeMode::Managed)), 0))
            ->toBe(['install-homebrew', 'install-formulae', 'create-machine']);
    });

    test('creates the machine with the resources it receives', function () {
        installHomebrew($this->homebrewPrefix, [...Homebrew::FORMULAE]);
        fakeHomebrewAndColima();

        $steps = installer()->plan(RuntimeMode::Managed, new Resources(6, 8, 200));

        expect($steps)->toHaveCount(1)
            ->and($steps[0]->action)->toBe(CheckFix::CreateMachine)
            ->and($steps[0]->resources)->toEqual(new Resources(6, 8, 200))
            ->and($steps[0]->description()->english())->toBe('Create the Dockyard machine with 6 CPUs, 8 GB of memory and 200 GB of disk, and start it.');
    });

    test('starts a machine that exists and is stopped, and leaves one that runs', function (string $machine, array $expected) {
        installHomebrew($this->homebrewPrefix, [...Homebrew::FORMULAE]);
        fakeHomebrewAndColima($machine);

        expect(array_column(planOf(installer()->plan(RuntimeMode::Managed)), 0))->toBe($expected);
    })->with([
        'stopped' => ['Stopped', ['start-machine']],
        'running' => ['Running', []],
    ]);

    test('has no machine step when colima is installed and does not answer', function () {
        installHomebrew($this->homebrewPrefix, [...Homebrew::FORMULAE]);
        fakeHomebrewAndColima(failing: ['list', 'start']);

        $steps = installer()->plan(RuntimeMode::Managed);
        installer()->run($steps);

        expect($steps)->toBe([]);
        $this->assertColimaDidntRun(['start']);
        $this->assertColimaDidntRun(['delete']);
    });

    test('creates the machine when colima is still to be installed', function () {
        installHomebrew($this->homebrewPrefix, ['docker']);
        config(['dockyard.machine.colima_binary' => null, 'dockyard.search_paths' => []]);
        app()->forgetInstance(ManagedColima::class);
        app()->forgetInstance(Runtimes::class);
        fakeHomebrewAndColima();

        expect(array_column(planOf(installer()->plan(RuntimeMode::Managed)), 0))
            ->toBe(['install-formulae', 'create-machine']);
    });
});

describe('running it', function () {
    test('goes in order: homebrew, its formulae, and the machine last', function () {
        Http::fake([
            'api.github.com/*' => Http::response(['tag_name' => '7.0.20', 'assets' => [[
                'name' => 'Homebrew.pkg',
                'browser_download_url' => 'https://github.com/Homebrew/brew/releases/download/7.0.20/Homebrew.pkg',
                'digest' => 'sha256:'.hash('sha256', 'package'),
            ]]]),
            'github.com/*' => Http::response('package'),
        ]);
        $this->host->shouldReceive('installPackage')->once()->andReturnUsing(fn () => installHomebrew($this->homebrewPrefix));
        $ran = fakeHomebrewAndColima();
        $output = '';

        installer()->run(installer()->plan(RuntimeMode::Managed), output: function (string $text) use (&$output) {
            $output .= $text;
        });

        $installs = array_values(array_filter(
            $ran->getArrayCopy(),
            fn (array $command) => in_array(array_slice($command, 0, 2), [[$this->brew, 'install'], [$this->colimaBinary, 'start']], true),
        ));

        expect($installs)->toBe([[$this->brew, 'install', 'colima'], [$this->colimaBinary, 'start', 'dockyard']])
            ->and($output)->toContain("→ Install Homebrew from its official package. macOS asks for an administrator password.\n")
            ->and(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::Managed);
    });

    test('stops at the first step that fails', function () {
        installHomebrew($this->homebrewPrefix);
        fakeHomebrewAndColima(failing: ['install']);

        expect(fn () => installer()->run(installer()->plan(RuntimeMode::Managed)))
            ->toThrow(DockyardException::class, 'Homebrew could not install colima, docker, docker-compose, docker-buildx, mkcert, nss');

        Process::assertDidntRun(fn (PendingProcess $p) => ((array) $p->command)[1] === 'start');
        expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External);
    });

    test('runs nothing when the resources do not fit this Mac', function () {
        installHomebrew($this->homebrewPrefix);
        fakeHomebrewAndColima();
        $steps = installer()->plan(RuntimeMode::Managed, new Resources(2, 64, 100));

        expect(fn () => installer()->run($steps))
            ->toThrow(DockyardException::class, 'The memory (GB) of the Dockyard machine must be between 2 and 14 on this Mac.');

        Process::assertDidntRun(fn (PendingProcess $p) => ((array) $p->command)[0] === $this->brew);
    });

    test('a retry after a failure does only what is still missing', function () {
        installHomebrew($this->homebrewPrefix);
        fakeHomebrewAndColima(failing: ['start']);

        expect(fn () => installer()->run(installer()->plan(RuntimeMode::Managed)))->toThrow(DockyardException::class);

        expect(planOf(installer()->plan(RuntimeMode::Managed)))->toBe([['create-machine', []]]);
    });
});
