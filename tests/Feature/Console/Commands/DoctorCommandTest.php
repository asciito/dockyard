<?php

use App\Dockyard\Host\Homebrew;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    installDockerCli($this->dockerBinary);
    $this->simulateMac();
});

/**
 * Docker answering with its plugins, and Colima with the Dockyard machine
 * in $machine (none: no machine).
 */
function fakeDoctorSystem(?string $machine = null): void
{
    test()->fakeDocker(results: [
        ...test()->colimaMachine($machine),
        "*'info'*" => Process::result(json_encode(['NCPU' => 8, 'MemTotal' => 8 * 1024 ** 3])),
    ]);
}

test('it lists every check and the mode, and passes when nothing blocks', function () {
    installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
    fakeDoctorSystem();

    $this->artisan('dockyard:doctor')
        ->expectsOutputToContain('external (your own Docker)')
        ->expectsOutputToContain('Homebrew')
        ->expectsOutputToContain('Installed with Homebrew: mkcert, nss.')
        ->expectsOutputToContain('Only with the Dockyard machine.')
        ->expectsOutputToContain('Dockyard has everything it needs.')
        ->assertSuccessful();
});

test('it fails when something blocks, and sends the user to the app to fix it', function () {
    fakeDoctorSystem();

    $this->artisan('dockyard:doctor')
        ->expectsOutputToContain('Dockyard installs its tools with Homebrew, which is not installed.')
        ->expectsOutputToContain('Open Dockyard to fix it: Settings → Environment.')
        ->assertFailed();
});

test('with the dockyard machine it says its state', function () {
    $this->useDockyardMachine();
    installHomebrew($this->homebrewPrefix, Homebrew::FORMULAE);
    fakeDoctorSystem('Stopped');

    $this->artisan('dockyard:doctor')
        ->expectsOutputToContain('managed (the Dockyard machine)')
        ->expectsOutputToContain('stopped')
        ->expectsOutputToContain('The Dockyard machine is stopped.')
        ->assertFailed();
});

test('json says the same, with the exit code', function () {
    $this->useDockyardMachine();
    installHomebrew($this->homebrewPrefix, Homebrew::FORMULAE);
    fakeDoctorSystem('Running');

    $exitCode = Artisan::call('dockyard:doctor', ['--json' => true]);
    $report = json_decode(Artisan::output(), true);

    expect($exitCode)->toBe(0)
        ->and($report['mode'])->toBe('managed')
        ->and($report['machine'])->toBe(['state' => 'running', 'cpus' => 4, 'memory' => 4, 'disk' => 100])
        ->and($report['ready'])->toBeTrue()
        ->and(array_column($report['checks'], 'status', 'id'))->toMatchArray(['docker' => 'not-applicable', 'machine' => 'passed', 'running' => 'passed']);
});

test('it changes nothing, even when something fails', function () {
    fakeDoctorSystem();

    $this->artisan('dockyard:doctor')->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array(((array) $p->command)[1] ?? null, ['install', 'start', 'upgrade'], true));
    expect(File::exists($this->home.'/config.json'))->toBeFalse();
});

test('it names the services that run node as root in the project folder, only when there are any', function () {
    installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
    fakeDoctorSystem();
    $this->artisan('dockyard:doctor')->doesntExpectOutputToContain('Node as root')->assertSuccessful();

    installDockerCli($this->dockerBinary);
    $this->linkedWithGeneratedCompose('front');
    $this->linked('shop', "services:\n  web:\n    image: nginx\n    ports: ['8080:80']\n  assets:\n    image: node:24\n    volumes: ['.:/app']\n  worker:\n    image: node:24\n    user: node\n    volumes: ['.:/app']\n  lint:\n    image: node:24\n    profiles: [tools]\n    volumes: ['.:/app']\n  ssr:\n    image: node:24\n");

    $exitCode = Artisan::call('dockyard:doctor');
    $output = Artisan::output();
    Artisan::call('dockyard:doctor', ['--json' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Node as root', 'shop: assets')->not->toContain('front')
        ->and(json_decode(Artisan::output(), true)['node_as_root'])->toBe([['project' => 'shop', 'services' => ['assets']]]);
});

test('it names the node service of a generated compose whose command the user changed', function () {
    installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
    fakeDoctorSystem();
    $this->linkedWithGeneratedCompose('front');
    $file = app(Paths::class)->generatedCompose('front');
    file_put_contents($file, str_replace('npm install &&', 'apk add git && npm install &&', (string) file_get_contents($file)));

    Artisan::call('dockyard:doctor', ['--json' => true]);

    expect(json_decode(Artisan::output(), true)['node_as_root'])->toBe([['project' => 'front', 'services' => ['app']]]);
});

test('it checks this Mac also when the registry cannot be read', function () {
    installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
    fakeDoctorSystem();
    $this->unreadableRegistryDatabase();

    $this->artisan('dockyard:doctor')->expectsOutputToContain('Dockyard has everything it needs.')->assertSuccessful();
});

test('it names the stubs the user edited, only when there are any', function () {
    installHomebrew($this->homebrewPrefix, ['mkcert', 'nss']);
    fakeDoctorSystem();
    $stub = app(Paths::class)->stub('addons/mysql.stub');

    $this->artisan('dockyard:doctor')->doesntExpectOutputToContain('stubs')->assertSuccessful();
    file_put_contents($stub, "# Mine\n", FILE_APPEND);

    $exitCode = Artisan::call('dockyard:doctor');
    // The terminal wraps long lines.
    $output = preg_replace('/\s+/', '', Artisan::output());
    Artisan::call('dockyard:doctor', ['--json' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Youeditedthesestubs', $stub)
        ->and(json_decode(Artisan::output(), true)['edited_stubs'])->toBe([$stub]);
});
