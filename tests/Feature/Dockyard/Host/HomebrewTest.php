<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Homebrew;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Paths;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->brew = $this->homebrewPrefix.'/bin/brew';
});

/**
 * The latest release of Homebrew on GitHub, whose package is $package, and
 * the package itself.
 */
function fakeHomebrewRelease(string $package = 'package', ?string $digest = null): void
{
    Http::fake([
        'api.github.com/*' => Http::response([
            'tag_name' => '7.0.20',
            'assets' => [[
                'name' => 'Homebrew.pkg',
                'browser_download_url' => 'https://github.com/Homebrew/brew/releases/download/7.0.20/Homebrew.pkg',
                'digest' => $digest ?? 'sha256:'.hash('sha256', $package),
            ]],
        ]),
        'github.com/*' => Http::response($package),
    ]);
}

test('homebrew is installed when brew is in its folder', function () {
    expect(app(Homebrew::class)->isInstalled())->toBeFalse();

    installHomebrew($this->homebrewPrefix);

    expect(app(Homebrew::class)->isInstalled())->toBeTrue();
});

test('a formula is installed when homebrew has it in its cellar, without asking brew', function () {
    installHomebrew($this->homebrewPrefix, ['colima']);

    expect(app(Homebrew::class)->has('colima'))->toBeTrue()
        ->and(app(Homebrew::class)->has('mkcert'))->toBeFalse();

    Process::assertNothingRan();
});

test('the version of a formula is the highest in its cellar, without its revision', function () {
    installHomebrew($this->homebrewPrefix, ['mkcert']);
    File::ensureDirectoryExists("{$this->homebrewPrefix}/Cellar/colima/0.8.1");
    File::ensureDirectoryExists("{$this->homebrewPrefix}/Cellar/colima/0.10.0_2");

    expect(app(Homebrew::class)->version('colima'))->toBe('0.10.0')
        ->and(app(Homebrew::class)->version('mkcert'))->toBeNull()
        ->and(app(Homebrew::class)->version('nss'))->toBeNull();

    Process::assertNothingRan();
});

test('only the formulae dockyard needs are accepted', function (Closure $call) {
    installHomebrew($this->homebrewPrefix);

    expect(fn () => $call(app(Homebrew::class)))->toThrow(InvalidArgumentException::class, '[wget] is not a formula Dockyard installs.');

    Process::assertNothingRan();
})->with([
    'has' => [fn (Homebrew $homebrew) => $homebrew->has('wget')],
    'install' => [fn (Homebrew $homebrew) => $homebrew->install(['colima', 'wget'])],
    'upgrade' => [fn (Homebrew $homebrew) => $homebrew->upgrade(['wget'])],
]);

test('installing runs brew only with the missing formulae and homebrew first in the path', function () {
    installHomebrew($this->homebrewPrefix, ['docker']);
    $this->fakeDocker(results: ["'{$this->brew}' *" => Process::result()]);

    app(Homebrew::class)->install(['colima', 'docker', 'mkcert']);

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$this->brew, 'install', 'colima', 'mkcert']
        && str_starts_with($p->environment['PATH'], $this->homebrewPrefix.'/bin:')
        && $p->environment['HOME'] === HomeDirectory::user()
        && $p->timeout === 1800);
});

test('the formulae dockyard installs are remembered, and not the ones the user had', function () {
    installHomebrew($this->homebrewPrefix, ['docker']);
    $this->fakeDocker(results: ["'{$this->brew}' *" => function () {
        installHomebrew($this->homebrewPrefix, ['colima']);

        return Process::result();
    }]);

    app(Homebrew::class)->install(['colima', 'docker']);

    expect(app(Homebrew::class)->installedByDockyard())->toBe(['colima']);
});

test('a failed install says so and still remembers what it installed', function () {
    installHomebrew($this->homebrewPrefix);
    $this->fakeDocker(results: ["'{$this->brew}' *" => function () {
        installHomebrew($this->homebrewPrefix, ['colima']);

        return Process::result(errorOutput: 'Error: mkcert: no bottle available', exitCode: 1);
    }]);

    expect(fn () => app(Homebrew::class)->install(['colima', 'mkcert']))
        ->toThrow(DockyardException::class, "Homebrew could not install colima, mkcert:\nError: mkcert: no bottle available");

    expect(app(Homebrew::class)->installedByDockyard())->toBe(['colima']);
});

test('brew that does not finish in time is reported as a failure', function () {
    installHomebrew($this->homebrewPrefix);
    $this->fakeDocker(results: ["'{$this->brew}' *" => $this->timesOut()]);

    expect(fn () => app(Homebrew::class)->install(['colima']))
        ->toThrow(DockyardException::class, '`brew install colima` did not finish within 1800 seconds. Is Homebrew responding?');
});

test('nothing runs when every formula is installed', function () {
    installHomebrew($this->homebrewPrefix, ['colima', 'docker']);

    app(Homebrew::class)->install(['colima', 'docker']);

    Process::assertNothingRan();
});

test('installing without homebrew fails with its reason', function () {
    expect(fn () => app(Homebrew::class)->install(['colima']))->toThrow(DockyardException::class, 'Homebrew is not installed.');
});

test('updating runs brew only with the installed formulae', function () {
    installHomebrew($this->homebrewPrefix, ['colima', 'docker']);
    $this->fakeDocker(results: ["'{$this->brew}' *" => Process::result()]);

    app(Homebrew::class)->upgrade(['colima', 'docker', 'mkcert']);

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$this->brew, 'upgrade', 'colima', 'docker']);
});

test('a failed update says so', function () {
    installHomebrew($this->homebrewPrefix, ['colima']);
    $this->fakeDocker(results: ["'{$this->brew}' *" => Process::result(errorOutput: 'Error: no network', exitCode: 1)]);

    expect(fn () => app(Homebrew::class)->upgrade(['colima']))->toThrow(DockyardException::class, 'Homebrew could not update colima');
});

test('homebrew is installed from the package of its latest release', function () {
    $this->simulateMac();
    fakeHomebrewRelease('the package');
    $installed = null;
    $this->host->shouldReceive('installPackage')->once()->andReturnUsing(function (string $path, string $prompt) use (&$installed) {
        $installed = [$path, file_get_contents($path), $prompt];
        installHomebrew($this->homebrewPrefix);
    });

    app(Homebrew::class)->installHomebrew();

    expect($installed[1])->toBe('the package')
        ->and($installed[2])->toBe('Dockyard wants to install Homebrew.')
        ->and($installed[0])->not->toBeFile();
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.github.com/repos/Homebrew/brew/releases/latest');
});

test('the homebrew package waits for the installer inside the dockyard home, readable by the user only', function () {
    $this->simulateMac();
    fakeHomebrewRelease('the package');
    $waiting = null;
    $this->host->shouldReceive('installPackage')->once()->andReturnUsing(function (string $path) use (&$waiting) {
        $waiting = [$path, fileperms($path) & 0777];
        installHomebrew($this->homebrewPrefix);
    });

    app(Homebrew::class)->installHomebrew();

    expect($waiting[0])->toStartWith(app(Paths::class)->temporary().'/')
        ->and($waiting[1])->toBe(0600);
});

test('a release without a digest fails before downloading anything', function () {
    $this->simulateMac();
    Http::fake(['api.github.com/*' => Http::response([
        'tag_name' => '7.0.20',
        'assets' => [['name' => 'Homebrew.pkg', 'browser_download_url' => 'https://github.com/Homebrew/brew/releases/download/7.0.20/Homebrew.pkg']],
    ])]);
    $this->host->shouldNotReceive('installPackage');

    expect(fn () => app(Homebrew::class)->installHomebrew())->toThrow(DockyardException::class, 'GitHub gives no checksum for the Homebrew package');
    Http::assertSentCount(1);
});

test('a damaged download is never installed', function () {
    $this->simulateMac();
    fakeHomebrewRelease('the package', digest: 'sha256:'.hash('sha256', 'another package'));
    $this->host->shouldNotReceive('installPackage');

    expect(fn () => app(Homebrew::class)->installHomebrew())->toThrow(DockyardException::class, 'The Homebrew package arrived damaged.');
});

test('a release without the package fails before downloading anything', function () {
    $this->simulateMac();
    Http::fake(['api.github.com/*' => Http::response(['tag_name' => '7.0.20', 'assets' => []])]);
    $this->host->shouldNotReceive('installPackage');

    expect(fn () => app(Homebrew::class)->installHomebrew())->toThrow(DockyardException::class, 'could not find the latest version of Homebrew');
    Http::assertSentCount(1);
});

test('installing homebrew when it is there does nothing', function () {
    installHomebrew($this->homebrewPrefix);
    Http::fake();

    app(Homebrew::class)->installHomebrew();

    Http::assertNothingSent();
});

test('a cask such as ngrok is installed when homebrew has it in its caskroom', function () {
    installHomebrew($this->homebrewPrefix);
    File::ensureDirectoryExists("{$this->homebrewPrefix}/Caskroom/ngrok");

    expect(app(Homebrew::class)->has('ngrok'))->toBeTrue()
        ->and(app(Homebrew::class)->has('cloudflared'))->toBeFalse();
});
