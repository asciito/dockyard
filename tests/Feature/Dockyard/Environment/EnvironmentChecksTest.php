<?php

use App\Dockyard\Cli\CliScript;
use App\Dockyard\Environment\Check;
use App\Dockyard\Environment\CheckFix;
use App\Dockyard\Environment\CheckId;
use App\Dockyard\Environment\CheckStatus;
use App\Dockyard\Environment\EnvironmentChecks;
use App\Dockyard\Host\Homebrew;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    installDockerCli($this->dockerBinary);
});

function environmentCheck(CheckId $id, ?RuntimeMode $mode = null): Check
{
    return app(EnvironmentChecks::class)->check($id, $mode);
}

test('every check is made, in the order they are shown', function () {
    $this->fakeColimaAndDocker();

    $ids = array_map(fn ($check) => $check->id, app(EnvironmentChecks::class)->all());

    expect($ids)->toBe([
        CheckId::Docker,
        CheckId::DockerResources,
        CheckId::Homebrew,
        CheckId::Tools,
        CheckId::Mkcert,
        CheckId::Machine,
        CheckId::Running,
        CheckId::Ports,
        CheckId::Dns,
        CheckId::Ca,
        CheckId::Cli,
    ]);
});

test('the checks are made for the mode in use unless another is asked', function () {
    $this->fakeColimaAndDocker();
    $this->useDockyardMachine();

    expect(environmentCheck(CheckId::Docker)->status)->toBe(CheckStatus::NotApplicable)
        ->and(environmentCheck(CheckId::Docker, RuntimeMode::External)->status)->toBe(CheckStatus::Passed);
});

describe('your docker', function () {
    test('passes with compose and buildx', function () {
        $this->fakeColimaAndDocker();

        expect(environmentCheck(CheckId::Docker)->status)->toBe(CheckStatus::Passed);
    });

    test('fails without the docker command, and the dockyard machine fixes it', function () {
        unlink($this->dockerBinary);
        $this->fakeColimaAndDocker();

        $check = environmentCheck(CheckId::Docker);

        expect($check->status)->toBe(CheckStatus::Failed)
            ->and($check->fix)->toBe(CheckFix::UseDockyardMachine)
            ->and($check->explanation->english())->toBe('There is no docker command on this Mac.');
    });

    test('fails and names the plugins it lacks or has older than dockyard needs', function (?string $composeVersion, ?string $buildxVersion, Closure $explanation) {
        $this->fakeColimaAndDocker(results: array_filter([
            "*'compose' 'version'*" => $composeVersion === null ? null : Process::result($composeVersion),
            "*'buildx' 'version'*" => Process::result($buildxVersion ?? '', exitCode: $buildxVersion === null ? 1 : 0),
        ]));

        $check = environmentCheck(CheckId::Docker);

        expect($check->blocks())->toBeTrue()
            ->and($check->fix)->toBe(CheckFix::UseDockyardMachine);
        $explanation(expect($check->explanation->english()));
    })->with([
        'lacks buildx' => [
            null,
            null,
            fn ($explanation) => $explanation->toBe('Your Docker does not have buildx.'),
        ],
        'older than needed' => [
            'Docker Compose version v2.20.3',
            'github.com/docker/buildx v0.17.1 6b4e3c1',
            fn ($explanation) => $explanation->toEndWith(":\n- compose 2.20.3 (Dockyard needs 2.24.4)"),
        ],
    ]);

    test('passes when a plugin does not say a version it can read', function () {
        $this->fakeColimaAndDocker(results: ["*'compose' 'version'*" => Process::result('Docker Compose version dev')]);

        expect(environmentCheck(CheckId::Docker)->status)->toBe(CheckStatus::Passed);
    });

    test('does not apply with the dockyard machine', function () {
        expect(environmentCheck(CheckId::Docker, RuntimeMode::Managed)->status)->toBe(CheckStatus::NotApplicable);
    });
});

describe('resources of your docker', function () {
    test('pass with 2 CPUs and 4 GB, which the engine reports a little short', function () {
        $this->fakeColimaAndDocker(results: ["*'info'*" => Process::result(json_encode(['NCPU' => 2, 'MemTotal' => (int) (3.8 * 1024 ** 3)]))]);

        expect(environmentCheck(CheckId::DockerResources)->status)->toBe(CheckStatus::Passed);
    });

    test('warn below 4 GB without blocking, and offer the dockyard machine', function () {
        $this->fakeColimaAndDocker(results: ["*'info'*" => Process::result(json_encode(['NCPU' => 2, 'MemTotal' => 2 * 1024 ** 3]))]);

        $check = environmentCheck(CheckId::DockerResources);

        expect($check->status)->toBe(CheckStatus::Warning)
            ->and($check->blocks())->toBeFalse()
            ->and($check->fix)->toBe(CheckFix::UseDockyardMachine);
    });

    test('do not apply while docker does not answer, nor with the dockyard machine', function () {
        $this->fakeColimaAndDocker(results: ["*'info'*" => Process::result(exitCode: 1)]);

        expect(environmentCheck(CheckId::DockerResources)->status)->toBe(CheckStatus::NotApplicable)
            ->and(environmentCheck(CheckId::DockerResources, RuntimeMode::Managed)->status)->toBe(CheckStatus::NotApplicable);
    });
});

describe('homebrew', function () {
    test('passes when it is installed', function () {
        installHomebrew($this->homebrewPrefix);

        expect(environmentCheck(CheckId::Homebrew)->status)->toBe(CheckStatus::Passed);
    });

    test('fails when it is missing, and dockyard installs it', function () {
        $check = environmentCheck(CheckId::Homebrew);

        expect($check->status)->toBe(CheckStatus::Failed)
            ->and($check->fix)->toBe(CheckFix::InstallHomebrew);
    });
});

describe('formulae', function () {
    test('the tools of the machine list only the missing ones and the ones older than dockyard needs', function (Closure $install, CheckFix $fix, array $formulae, ?string $ending) {
        $install->call($this);

        $check = environmentCheck(CheckId::Tools, RuntimeMode::Managed);

        expect($check->status)->toBe(CheckStatus::Failed)
            ->and($check->fix)->toBe($fix)
            ->and($check->formulae)->toBe($formulae);

        if ($ending !== null) {
            expect($check->explanation->english())->toEndWith($ending);
        }
    })->with([
        'missing' => [
            fn () => installHomebrew($this->homebrewPrefix, ['colima', 'docker']),
            CheckFix::InstallFormulae,
            ['docker-compose', 'docker-buildx'],
            null,
        ],
        'older, and the unknown versions pass' => [
            function () {
                installHomebrew($this->homebrewPrefix, Homebrew::MACHINE_FORMULAE);
                File::ensureDirectoryExists("{$this->homebrewPrefix}/Cellar/colima/0.8.1_1");
                File::ensureDirectoryExists("{$this->homebrewPrefix}/Cellar/docker-compose/2.30.0");
            },
            CheckFix::UpgradeFormulae,
            ['colima'],
            ":\n- colima 0.8.1 (Dockyard needs 0.9.0)",
        ],
    ]);

    test('the tools of the machine pass when homebrew has them all', function () {
        installHomebrew($this->homebrewPrefix, Homebrew::MACHINE_FORMULAE);

        expect(environmentCheck(CheckId::Tools, RuntimeMode::Managed)->status)->toBe(CheckStatus::Passed);
    });

    test('the tools of the machine do not apply with your docker', function () {
        expect(environmentCheck(CheckId::Tools, RuntimeMode::External)->status)->toBe(CheckStatus::NotApplicable);
    });

    test('mkcert needs nss too, in both modes', function (RuntimeMode $mode) {
        installHomebrew($this->homebrewPrefix, ['mkcert']);

        $check = environmentCheck(CheckId::Mkcert, $mode);

        expect($check->blocks())->toBeTrue()
            ->and($check->formulae)->toBe(['nss']);
    })->with([RuntimeMode::External, RuntimeMode::Managed]);
});

describe('the dockyard machine', function () {
    test('passes when it exists, stopped or running', function (string $status) {
        installHomebrew($this->homebrewPrefix, ['colima']);
        $this->fakeColimaAndDocker($status);

        $check = environmentCheck(CheckId::Machine, RuntimeMode::Managed);

        expect($check->status)->toBe(CheckStatus::Passed)
            ->and($check->explanation->english())->toBe('4 CPUs, 6 GB of memory and 100 GB of disk.');
    })->with(['Running', 'Stopped']);

    test('fails when it was not created, and dockyard creates it, or nothing to do when an installed colima does not answer', function (bool $colimaFails, ?CheckFix $fix) {
        installHomebrew($this->homebrewPrefix, ['colima']);
        $this->fakeColimaAndDocker(results: $colimaFails ? [$this->colimaCommand("'list' '--json'*") => Process::result(exitCode: 1)] : []);

        $check = environmentCheck(CheckId::Machine, RuntimeMode::Managed);

        expect($check->status)->toBe(CheckStatus::Failed)
            ->and($check->fix)->toBe($fix);
    })->with([
        'not created' => [false, CheckFix::CreateMachine],
        'colima does not answer' => [true, null],
    ]);

    test('is created once colima is installed', function () {
        $this->fakeColimaAndDocker(results: [$this->colimaCommand("'list' '--json'*") => Process::result(exitCode: 1)]);

        expect(environmentCheck(CheckId::Machine, RuntimeMode::Managed)->fix)->toBe(CheckFix::CreateMachine);
    });

    test('does not apply with your docker', function () {
        expect(environmentCheck(CheckId::Machine, RuntimeMode::External)->status)->toBe(CheckStatus::NotApplicable);
    });
});

describe('docker running', function () {
    test('with your docker, passes when it answers', function () {
        $this->fakeColimaAndDocker();

        expect(environmentCheck(CheckId::Running, RuntimeMode::External)->status)->toBe(CheckStatus::Passed);
    });

    test('with your docker, fails and asks the user to start it', function () {
        $this->fakeColimaAndDocker(results: ["*'version' '--format'*" => Process::result(exitCode: 1)]);

        $check = environmentCheck(CheckId::Running, RuntimeMode::External);

        expect($check->status)->toBe(CheckStatus::Failed)
            ->and($check->fix)->toBeNull()
            ->and($check->explanation->english())->toContain('Start Docker Desktop, OrbStack or Colima');
    });

    test('with the dockyard machine, follows what colima says', function (?string $status, CheckStatus $expected, ?CheckFix $fix) {
        installHomebrew($this->homebrewPrefix, ['colima']);
        $this->fakeColimaAndDocker($status);

        $check = environmentCheck(CheckId::Running, RuntimeMode::Managed);

        expect($check->status)->toBe($expected)
            ->and($check->fix)->toBe($fix);
    })->with([
        'running' => ['Running', CheckStatus::Passed, null],
        'stopped' => ['Stopped', CheckStatus::Failed, CheckFix::StartMachine],
        'missing' => [null, CheckStatus::Failed, CheckFix::CreateMachine],
    ]);
});

describe('router ports', function () {
    test('pass when they are free', function () {
        $this->fakeColimaAndDocker();

        expect(environmentCheck(CheckId::Ports)->status)->toBe(CheckStatus::Passed);
    });

    test('pass when the router itself holds them', function () {
        $this->fakeDocker(['dockyard' => ['caddy' => 'running']]);
        $this->host->shouldReceive('portInUse')->andReturn(true);

        expect(environmentCheck(CheckId::Ports)->status)->toBe(CheckStatus::Passed);
    });

    test('warn and name the program that holds one', function () {
        $this->fakeColimaAndDocker();
        app(Settings::class)->update(['http_port' => 8080, 'https_port' => 8443]);
        $this->host->shouldReceive('portInUse')->andReturnUsing(fn (int $port) => $port === 8443);
        $this->host->shouldReceive('listenerOf')->with(8443)->andReturn(4321);
        $this->host->shouldReceive('processName')->with(4321)->andReturn('nginx');

        $check = environmentCheck(CheckId::Ports);

        expect($check->status)->toBe(CheckStatus::Warning)
            ->and($check->fix)->toBe(CheckFix::ChangeRouterPorts)
            ->and($check->explanation->english())->toBe("Other programs use the router's ports:\n- port 8443, by nginx (PID 4321)");
    });

    test('warn when macOS does not name the program', function () {
        $this->fakeColimaAndDocker();
        $this->host->shouldReceive('portInUse')->andReturn(true);

        expect(environmentCheck(CheckId::Ports)->explanation->english())
            ->toBe("Other programs use the router's ports:\n- port 80, by a program macOS does not name\n- port 443, by a program macOS does not name");
    });
});

describe('the checks that never block', function () {
    test('.localhost names warn when they do not resolve', function () {
        $this->host->shouldReceive('resolves')->andReturn(false);

        expect(environmentCheck(CheckId::Dns)->status)->toBe(CheckStatus::Warning);
    });

    test('the certificate authority is created, then trusted', function () {
        $this->fakeColimaAndDocker(results: ["*'verify-cert'*" => Process::result(exitCode: 1)]);

        expect(environmentCheck(CheckId::Ca)->fix)->toBe(CheckFix::CreateCa);

        $this->installCa();

        expect(environmentCheck(CheckId::Ca))
            ->status->toBe(CheckStatus::Warning)
            ->fix->toBe(CheckFix::TrustCa);
    });

    test('the certificate authority passes once macOS trusts it', function () {
        $this->fakeColimaAndDocker(results: $this->certificateTools());
        $this->installCa();

        expect(environmentCheck(CheckId::Ca)->status)->toBe(CheckStatus::Passed);
    });

    test('the dockyard command is installed when it is missing, and passes once it is this app\'s', function () {
        expect(environmentCheck(CheckId::Cli))
            ->status->toBe(CheckStatus::Warning)
            ->fix->toBe(CheckFix::InstallCli);

        $this->host->shouldReceive('isCliInstalled')->andReturn(true);

        expect(environmentCheck(CheckId::Cli)->status)->toBe(CheckStatus::Passed);
    });

    test('a dockyard command that is not this app\'s is reinstalled, saying why', function (string $installed, string $why) {
        $apps = $this->projectFolder('apps');
        file_put_contents(config('dockyard.cli_path'), installedCliScript($installed, $apps));

        expect(environmentCheck(CheckId::Cli))
            ->status->toBe(CheckStatus::Warning)
            ->fix->toBe(CheckFix::ReinstallCli)
            ->and(environmentCheck(CheckId::Cli)->explanation->english())->toContain(str_replace('{apps}', $apps, $why));
    })->with([
        'not a dockyard command' => ['foreign', 'is not the Dockyard command'],
        'its app was moved' => ['moved', 'no longer at {apps}/Old/Dockyard.app: it was moved or deleted'],
        'another copy of dockyard' => ['another copy', "runs the Dockyard at {apps}/Jane's apps/Dockyard.app"],
        'another version of this one' => ['another version', 'is from another version of Dockyard'],
    ]);
});

/**
 * The `dockyard` script found in the PATH: not Dockyard's, one whose app
 * was moved, one of another copy of Dockyard (in $apps) or one of another
 * version of this app.
 *
 * @param  'foreign'|'moved'|'another copy'|'another version'  $installed
 */
function installedCliScript(string $installed, string $apps): string
{
    $artisan = match ($installed) {
        'foreign' => null,
        'moved' => "{$apps}/Old/Dockyard.app/Contents/Resources/app/artisan",
        'another copy' => "{$apps}/Jane's apps/Dockyard.app/Contents/Resources/app/artisan",
        'another version' => base_path('artisan'),
    };

    if ($artisan === null) {
        return "#!/bin/sh\necho hello\n";
    }

    if ($installed === 'another copy') {
        File::ensureDirectoryExists(dirname($artisan));
        file_put_contents($artisan, '');
    }

    $home = $installed === 'another version' ? '/an/older/home' : '/home';

    return CliScript::render(PHP_BINARY, $artisan, $home, '/storage', '/app.sqlite');
}

describe('mandatory', function () {
    test('with your docker, only the docker command and its plugins', function () {
        $this->fakeColimaAndDocker();

        $ids = array_map(fn ($check) => $check->id, app(EnvironmentChecks::class)->mandatory(RuntimeMode::External));

        expect($ids)->toBe([CheckId::Docker]);
    });

    test('with the dockyard machine, its tools and that it exists, running or not', function () {
        installHomebrew($this->homebrewPrefix, Homebrew::MACHINE_FORMULAE);
        $this->fakeColimaAndDocker('Stopped');
        $this->useDockyardMachine();

        $checks = app(EnvironmentChecks::class)->mandatory();

        expect(array_map(fn ($check) => $check->id, $checks))->toBe([CheckId::Tools, CheckId::Machine])
            ->and(array_filter($checks, fn ($check) => $check->blocks()))->toBe([]);
    });

    test('ask nothing that waits for docker', function () {
        installHomebrew($this->homebrewPrefix, Homebrew::MACHINE_FORMULAE);
        $this->fakeColimaAndDocker('Running');

        app(EnvironmentChecks::class)->mandatory(RuntimeMode::External);
        app(EnvironmentChecks::class)->mandatory(RuntimeMode::Managed);

        Process::assertDidntRun(fn ($process) => in_array('info', (array) $process->command, true) || in_array('ps', (array) $process->command, true));
    });
});
