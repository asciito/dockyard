<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Editor;
use App\Dockyard\Host\Host;
use App\Dockyard\Host\Terminal;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->ca = $this->projectFolder('ca', ['rootCA.pem' => 'certificate']).'/rootCA.pem';
});

test('the ca is trusted only when macos trust evaluation passes', function () {
    $this->fakeDocker(results: ['*verify-cert*' => Process::sequence()->push(Process::result(exitCode: 1))->push(Process::result())]);
    $host = app(Host::class);

    expect($host->isCaTrusted($this->ca))->toBeFalse();
    expect($host->isCaTrusted($this->ca))->toBeTrue();
    expect($host->isCaTrusted(null))->toBeFalse();
});

test('trusting the ca runs as the user in the login keychain, for tls only', function () {
    $this->fakeDocker(results: ["'security' *" => Process::result()]);
    $this->setHostEnvironment(['HOME' => '/Users/jane']);

    app(Host::class)->trustCa($this->ca);

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['security', 'add-trusted-cert', '-r', 'trustRoot', '-p', 'ssl', '-k', '/Users/jane/Library/Keychains/login.keychain-db', $this->ca]);
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('osascript', (array) $p->command, true));
});

test('trusting fails loudly when macos still does not trust the ca', function () {
    $this->fakeDocker(results: ['*verify-cert*' => Process::result(exitCode: 1), "'security' *" => Process::result()]);

    expect(fn () => app(Host::class)->trustCa($this->ca))->toThrow(DockyardException::class, 'macOS still does not trust it');
});

test('a trust dialog macos does not close in time is reported as a failure', function () {
    $this->fakeDocker(results: ["'security' 'add-trusted-cert'*" => $this->timesOut()]);

    expect(fn () => app(Host::class)->trustCa($this->ca))
        ->toThrow(DockyardException::class, 'did not finish within 300 seconds. Is macOS responding?');
});

test('a step of untrusting the ca that times out does not stop the other', function () {
    $this->fakeDocker(results: ["'security' 'remove-trusted-cert'*" => $this->timesOut(), "'security' *" => Process::result()]);

    app(Host::class)->untrustCa($this->ca, '23EFD8B7E9B3D21D024B3E58D05689040E67AE05');

    Process::assertRan(fn (PendingProcess $p) => ($p->command[1] ?? null) === 'delete-certificate');
});

test('untrusting the ca deletes it from the login keychain by the fingerprint it is given, even when its file is gone', function () {
    $this->fakeDocker(results: ["'security' *" => Process::result()]);
    $this->setHostEnvironment(['HOME' => '/Users/jane']);

    app(Host::class)->untrustCa(dirname($this->ca).'/missing.pem', '23EFD8B7E9B3D21D024B3E58D05689040E67AE05');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['security', 'delete-certificate', '-Z', '23EFD8B7E9B3D21D024B3E58D05689040E67AE05', '/Users/jane/Library/Keychains/login.keychain-db']);
});

test('untrusting a ca whose fingerprint is not known deletes nothing from the login keychain', function () {
    $this->fakeDocker(results: ["'security' *" => Process::result()]);

    app(Host::class)->untrustCa($this->ca, null);

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['security', 'remove-trusted-cert', $this->ca]);
    Process::assertDidntRun(fn (PendingProcess $p) => ($p->command[1] ?? null) === 'delete-certificate');
});

test('a port counts as taken when something listens on either loopback address', function (string $listening) {
    $this->host->shouldReceive('portInUse', 'listensOnIpv6Loopback')->passthru();
    $this->host->shouldReceive('acceptsConnections')->andReturnUsing(fn (string $address, int $port) => $address === $listening && $port === 15173);

    expect($this->host->portInUse(15173))->toBeTrue()
        ->and($this->host->portInUse(15174))->toBeFalse();
})->with(['127.0.0.1', '[::1]']);

test('on macos a volume mount does not mark as local is a network volume', function (string $flags, bool $network) {
    $this->host->shouldReceive('isOnNetworkVolume')->passthru();
    $this->fakeDocker(results: [
        "*'df'*" => Process::result("Filesystem 512-blocks Used Available Capacity  Mounted on\n//jane@nas/Share 100 50 50 50%    /Volumes/My Share\n"),
        "*'mount'*" => Process::result("/dev/disk3s1 on /System/Volumes/Data (apfs, local, journaled)\n//jane@nas/Share on /Volumes/My Share ({$flags})\n"),
    ]);

    expect($this->host->isOnNetworkVolume(dirname($this->home)))->toBe($network);
})->with([
    'smb' => ['smbfs, nodev, nosuid, mounted by jane', true],
    'local disk' => ['apfs, local, nodev, nosuid, journaled', false],
]);

test('the macos version is the major version sw_vers reports, or none when it fails', function () {
    $this->host->shouldReceive('macOSVersion')->passthru();
    $this->fakeDocker(results: ["*'sw_vers'*" => Process::sequence()
        ->push(Process::result("15.5\n"))
        ->push(Process::result(exitCode: 1))]);

    expect($this->host->macOSVersion())->toBe(15)
        ->and($this->host->macOSVersion())->toBeNull();
});

test('the process listening on a port is the one lsof names', function () {
    $this->host->shouldReceive('listenerOf')->passthru();
    $this->fakeDocker(results: [
        "*'-iTCP:4000'*" => Process::result("24817\n"),
        "*'-iTCP:4001'*" => Process::result(exitCode: 1),
    ]);

    expect($this->host->listenerOf(4000))->toBe(24817)
        ->and($this->host->listenerOf(4001))->toBeNull();
});

/** The shell command inside the `do shell script` of an osascript call. */
function privilegedCommand(PendingProcess $process): ?string
{
    $script = $process->command[2] ?? '';

    if (($process->command[0] ?? null) !== 'osascript' || ! preg_match('/^do shell script "((?:[^"\\\\]|\\\\.)*)"/', $script, $match)) {
        return null;
    }

    return stripcslashes($match[1]);
}

test('a file that needs administrator rights travels inside the privileged command', function () {
    $this->fakeDocker(results: ["'osascript' *" => Process::result()]);
    $contents = "#!/bin/sh\necho \"it's here\"\n";

    app(Host::class)->installCli('/dockyard-tests/bin/dockyard', $contents);

    Process::assertRan(function (PendingProcess $process) use ($contents) {
        $command = privilegedCommand($process);

        return $command !== null
            && str_contains($command, escapeshellarg(base64_encode($contents)))
            && str_contains($command, "mktemp '/dockyard-tests/bin/.dockyard.XXXXXX'")
            && ! str_contains($command, sys_get_temp_dir());
    });
});

test('the privileged command writes the file with its mode and leaves nothing behind', function () {
    $this->fakeDocker(results: ["'osascript' *" => Process::result()]);
    $target = $this->projectFolder('cli').'/usr/local/bin/dockyard';
    $contents = "#!/bin/sh\necho \"it's here\"\n";

    app(Host::class)->installCli($target, $contents);

    $command = null;
    Process::assertRan(function (PendingProcess $process) use (&$command) {
        return ($command = privilegedCommand($process)) !== null;
    });

    // Run it as this user: only the administrator rights are missing.
    (new Symfony\Component\Process\Process(['sh', '-c', $command]))->mustRun();

    expect(file_get_contents($target))->toBe($contents);
    expect(fileperms($target) & 0777)->toBe(0755);
    expect(glob(dirname($target).'/.dockyard.*'))->toBe([]);
});

test('a file dockyard cannot write where it has the rights is reported and not retried as administrator', function () {
    $target = $this->projectFolder('cli', ['bin/dockyard/keep' => '']).'/bin/dockyard';

    expect(fn () => app(Host::class)->installCli($target, "#!/bin/sh\n"))
        ->toThrow(DockyardException::class, "Dockyard could not write {$target}.");

    Process::assertDidntRun(fn (PendingProcess $p) => privilegedCommand($p) !== null);
});

test('a package is installed as administrator only after macos accepts it, and checked again on its own copy', function () {
    $this->fakeDocker(results: ["'spctl' *" => Process::result(), "'osascript' *" => Process::result()]);

    app(Host::class)->installPackage('/tmp/dockyard-homebrew.pkg', 'Dockyard wants to install Homebrew.');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['spctl', '--assess', '--type', 'install', '/tmp/dockyard-homebrew.pkg']);
    Process::assertRan(function (PendingProcess $process) {
        $command = privilegedCommand($process);

        return $command !== null
            && str_contains($command, "cp '/tmp/dockyard-homebrew.pkg' \"\$dir/package.pkg\" && spctl --assess --type install \"\$dir/package.pkg\" && installer -pkg \"\$dir/package.pkg\" -target /")
            && str_contains($process->command[2], 'with prompt "Dockyard wants to install Homebrew."');
    });
});

test('a package macos does not accept is never installed', function () {
    $this->fakeDocker(results: ["'spctl'*" => Process::result(errorOutput: 'rejected', exitCode: 3)]);

    expect(fn () => app(Host::class)->installPackage('/tmp/dockyard-homebrew.pkg', 'Dockyard wants to install Homebrew.'))
        ->toThrow(DockyardException::class, 'macOS does not trust the package dockyard-homebrew.pkg, so it was not installed.');

    Process::assertDidntRun(fn (PendingProcess $p) => privilegedCommand($p) !== null);
});

test('a package check that does not finish in time is reported as a failure and installs nothing', function () {
    $this->fakeDocker(results: ["'spctl' *" => $this->timesOut()]);

    expect(fn () => app(Host::class)->installPackage('/tmp/dockyard-homebrew.pkg', 'Dockyard wants to install Homebrew.'))
        ->toThrow(DockyardException::class, 'did not finish within 60 seconds. Is macOS responding?');

    Process::assertDidntRun(fn (PendingProcess $p) => privilegedCommand($p) !== null);
});

test('an administrator prompt left unanswered is reported as a failure', function () {
    $this->fakeDocker(results: ["'osascript' *" => $this->timesOut()]);

    expect(fn () => app(Host::class)->installCli('/dockyard-tests/bin/dockyard', "#!/bin/sh\n"))
        ->toThrow(DockyardException::class, '`osascript` did not finish within 120 seconds. Is macOS responding?');
});

test('the editor opens with its command, or with its app when the command is missing', function () {
    $this->fakeDocker(results: ["'zed' *" => Process::result(exitCode: 127), "'open' *" => Process::result()]);

    app(Host::class)->openInEditor('/projects/shop', Editor::Zed);

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['zed', '/projects/shop']);
    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', '-a', 'Zed', '/projects/shop']);
});

test('an editor that is not installed says so', function () {
    $this->fakeDocker(results: ["'zed' *" => Process::result(exitCode: 127), "'open'*" => Process::result(exitCode: 1)]);

    expect(fn () => app(Host::class)->openInEditor('/projects/shop', Editor::Zed))
        ->toThrow(DockyardException::class, 'Zed is not installed. Choose another editor in Settings.');
});

test('each terminal opens in the folder', function (Terminal $terminal, array $command) {
    $this->fakeDocker(results: ["'open' *" => Process::result()]);

    app(Host::class)->openTerminal('/projects/my shop', $terminal);

    Process::assertRan(fn (PendingProcess $p) => $p->command === $command);
})->with([
    'terminal' => [Terminal::Terminal, ['open', '-a', 'Terminal', '/projects/my shop']],
    'iterm2' => [Terminal::ITerm, ['open', '-a', 'iTerm', '/projects/my shop']],
    'warp, with its link' => [Terminal::Warp, ['open', 'warp://action/new_window?path=%2Fprojects%2Fmy%20shop']],
]);

test('a terminal that is not installed says so', function () {
    $this->fakeDocker(results: ["'open' *" => Process::result(exitCode: 1)]);

    expect(fn () => app(Host::class)->openTerminal('/projects/shop', Terminal::Ghostty))
        ->toThrow(DockyardException::class, 'Ghostty is not installed. Choose another terminal in Settings.');
});

test('opening something that does not finish in time counts as not opened', function () {
    $this->fakeDocker(results: ["'open' *" => $this->timesOut()]);
    $host = app(Host::class);

    $host->open('https://shop.localhost');

    expect($host->openWith('TablePlus', 'mysql://localhost'))->toBeFalse()
        ->and($host->openInBackground('OrbStack'))->toBeFalse()
        ->and(fn () => $host->openTerminal('/projects/shop', Terminal::Ghostty))->toThrow(DockyardException::class, 'did not finish within 60 seconds. Is macOS responding?');
});

test('an editor command that does not finish in time falls back to its app', function () {
    $this->fakeDocker(results: ["'zed' *" => $this->timesOut(), "'open' *" => Process::result()]);

    app(Host::class)->openInEditor('/projects/shop', Editor::Zed);

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', '-a', 'Zed', '/projects/shop']);
});

test('an application is installed when its bundle is in one of the applications folders', function () {
    $home = $this->projectFolder('user');
    $this->setHostEnvironment(['HOME' => $home]);
    $this->installApplications('Ghostty');
    config(['dockyard.application_paths' => [...config('dockyard.application_paths'), '~/Applications']]);
    mkdir("{$home}/Applications/PhpStorm.app", recursive: true);

    expect(app(Host::class)->hasApplication('Ghostty'))->toBeTrue()
        ->and(app(Host::class)->hasApplication('PhpStorm'))->toBeTrue()
        ->and(app(Host::class)->hasApplication('Warp'))->toBeFalse();
});

test('a launch agent the user turned off reads as disabled, in either format launchctl uses', function (string $listing, bool $disabled) {
    $this->fakeDocker(results: ["*'print-disabled'*" => Process::result("disabled services = {\n{$listing}\n}\n")]);
    $this->host->shouldReceive('isLaunchAgentDisabled')->passthru();

    expect(app(Host::class)->isLaunchAgentDisabled('mx.aydev.dockyard.login'))->toBe($disabled);
})->with([
    'disabled' => ["\t\"mx.aydev.dockyard.login\" => disabled", true],
    'true' => ["\t\"mx.aydev.dockyard.login\" => true", true],
    'enabled' => ["\t\"mx.aydev.dockyard.login\" => enabled", false],
    'another label' => ["\t\"mx.aydev.dockyard.login.other\" => disabled", false],
    'not listed' => ['', false],
]);
