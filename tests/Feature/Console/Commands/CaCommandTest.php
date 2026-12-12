<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker(results: $this->certificateTools());
});

/**
 * Process results for fakeDocker() where mkcert creates the
 * local CA, as the real one does on first use.
 *
 * @return array<string, Closure>
 */
function mkcertCreatesTheCa(): array
{
    return ['*bootstrap.pem*' => function () {
        test()->installCa();

        return Process::result();
    }];
}

test('ca creates the local certificate authority', function () {
    $this->artisan('dockyard:ca', ['--no-trust' => true, '--operation' => 'ca'])->assertSuccessful();

    expect(app(Operations::class)->state(OperationKey::certificateAuthority())->message?->english())->toBe('Certificate authority ready');
});

test('ca with no trust never asks macos to trust it', function () {
    $this->artisan('dockyard:ca', ['--no-trust' => true])->assertSuccessful();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('add-trusted-cert', (array) $p->command, true));
});

test('a new ca is loaded into the running router right away', function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: mkcertCreatesTheCa());

    $this->artisan('dockyard:ca', ['--no-trust' => true])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$this->dockerBinary, 'restart', 'dockyard-caddy']);
    expect(file_get_contents(app(Paths::class)->caddyfile()))->toContain('Dockyard Local CA');
});

test('with the router stopped, a new ca is written to its caddyfile for the next start', function () {
    $this->fakeDocker(results: mkcertCreatesTheCa());

    $this->artisan('dockyard:ca', ['--no-trust' => true])->assertSuccessful();

    expect(file_get_contents(app(Paths::class)->caddyfile()))->toContain('Dockyard Local CA');
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('restart', (array) $p->command, true));
});

test('a router that fails to load the new ca leaves a warning', function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [
        ...mkcertCreatesTheCa(),
        "*'restart'*" => Process::result(errorOutput: 'container is restarting', exitCode: 1),
    ]);

    $this->artisan('dockyard:ca', ['--no-trust' => true, '--operation' => 'ca'])->assertSuccessful();

    expect(app(Operations::class)->state(OperationKey::certificateAuthority())->warnings[0]->english())->toContain('Caddy rejected the new configuration');
});

test('ca trust asks macos to trust the existing ca', function () {
    $this->installCa();
    $this->fakeDocker(results: ['*verify-cert*' => Process::sequence()->push(Process::result(exitCode: 1))->push(Process::result()), ...$this->certificateTools()]);

    $this->artisan('dockyard:ca', ['action' => 'trust', '--operation' => 'ca'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => in_array('add-trusted-cert', (array) $p->command, true));
    expect(app(Operations::class)->state(OperationKey::certificateAuthority())->message?->english())->toBe('macOS trusts the certificate authority');
});

test('a cancelled trust dialog is reported to the operation', function () {
    $this->installCa();
    $this->fakeDocker(results: $this->cancelledTrustDialog());

    $this->artisan('dockyard:ca', ['action' => 'trust', '--operation' => 'ca'])->assertFailed();

    $operation = app(Operations::class)->state(OperationKey::certificateAuthority());

    expect($operation)
        ->successful->toBeFalse();
    expect($operation->message?->english())->toBe('Trusting the certificate authority was cancelled.');
});

test('ca trust without a ca says to create it first', function () {
    $this->artisan('dockyard:ca', ['action' => 'trust'])
        ->expectsOutputToContain('There is no local certificate authority yet. Create it first.')
        ->assertFailed();
});

test('ca trust also makes firefox trust the ca, even when macos already does', function () {
    $this->installCa();

    $this->artisan('dockyard:ca', ['action' => 'trust'])->assertSuccessful();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('add-trusted-cert', (array) $p->command, true));
    Process::assertRan(fn (PendingProcess $p) => $p->command === [config('dockyard.mkcert_binary'), '-install'] && $p->environment['TRUST_STORES'] === 'nss');
});

test('a firefox that refuses the ca leaves a warning, and macos still trusts it', function () {
    $this->installCa();
    $this->fakeDocker(results: ["*'-install'*" => Process::result(errorOutput: 'ERROR: failed to execute certutil', exitCode: 1), ...$this->certificateTools()]);

    $this->artisan('dockyard:ca', ['action' => 'trust', '--operation' => 'ca'])->assertSuccessful();

    $operation = app(Operations::class)->state(OperationKey::certificateAuthority());
    expect($operation->message?->english())->toBe('macOS trusts the certificate authority')
        ->and($operation->warnings[0]->english())->toBe("macOS trusts the local CA, but Firefox does not. Firefox could not be made to trust the certificate authority:\nERROR: failed to execute certutil");
});

test('ca untrust takes the ca out of the login keychain and firefox', function () {
    $this->installCa();

    $this->artisan('dockyard:ca', ['action' => 'untrust', '--operation' => 'ca'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => in_array('remove-trusted-cert', (array) $p->command, true));
    Process::assertRan(fn (PendingProcess $p) => $p->command === [config('dockyard.mkcert_binary'), '-uninstall'] && $p->environment['TRUST_STORES'] === 'nss');
    expect(app(Operations::class)->state(OperationKey::certificateAuthority())->message?->english())->toBe('macOS no longer trusts the certificate authority');
});

test('ca rotate replaces the ca and issues new certificates for the projects with https', function () {
    $this->installCa();
    file_put_contents(app(Paths::class)->caCertificate(), 'old cert');
    $this->linked('shop', https: true);
    $this->linked('blog', https: false);
    $this->fakeDocker(results: [...mkcertCreatesTheCa(), ...$this->certificateTools()]);

    $this->artisan('dockyard:ca', ['action' => 'rotate', '--operation' => 'ca'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => in_array('remove-trusted-cert', (array) $p->command, true));
    Process::assertRan(fn (PendingProcess $p) => in_array('shop.localhost', (array) $p->command, true));
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('blog.localhost', (array) $p->command, true));
    expect(file_get_contents(app(Paths::class)->caCertificate()))->toBe('cert')
        ->and(app(Operations::class)->state(OperationKey::certificateAuthority())->message?->english())->toBe('Certificate authority renewed');
});

test('after a new ca, caddy forgets the certificates the old one signed', function () {
    $this->installCa();
    $this->fakeDocker(results: [
        ...mkcertCreatesTheCa(),
        "*'volume' 'ls'*" => Process::result("dockyard_caddy_data\n"),
        ...$this->certificateTools(),
    ]);

    $this->artisan('dockyard:ca', ['action' => 'rotate', '--force' => true])->assertSuccessful();

    $keep = 'KEEP=ca-'.substr(sha1('cert'), 0, 12);
    Process::assertRan(fn (PendingProcess $p) => in_array('run', (array) $p->command, true) && in_array($keep, (array) $p->command, true));
});

test('a refused trust after rotating leaves the new ca in place, with a warning', function () {
    $this->installCa();
    $this->fakeDocker(results: [...mkcertCreatesTheCa(), ...$this->cancelledTrustDialog(), ...$this->certificateTools()]);

    $this->artisan('dockyard:ca', ['action' => 'rotate', '--operation' => 'ca'])->assertSuccessful();

    expect(app(Operations::class)->state(OperationKey::certificateAuthority())->warnings[0]->english())
        ->toStartWith('The new certificate authority is ready, but browsers will warn until macOS trusts it.');
});

test('ca remove deletes the ca with every certificate it signed', function () {
    $this->installCa();
    $this->linked('shop', https: true);
    $this->installCertificate('shop');

    $this->artisan('dockyard:ca', ['action' => 'remove', '--operation' => 'ca'])->assertSuccessful();

    $paths = app(Paths::class);
    Process::assertRan(fn (PendingProcess $p) => in_array('remove-trusted-cert', (array) $p->command, true));
    expect($paths->caCertificate())->not->toBeFile()
        ->and($paths->certificate('shop'))->not->toBeFile()
        ->and(file_get_contents($paths->caddyfile()))->not->toContain('Dockyard Local CA')
        ->and(app(Operations::class)->state(OperationKey::certificateAuthority())->message?->english())->toBe('Certificate authority deleted');
});

test('rotating or removing the ca asks first', function (string $action) {
    $this->installCa();

    $this->artisan('dockyard:ca', ['action' => $action])
        ->expectsConfirmation($action === 'rotate' ? 'Renew the certificate authority?' : 'Delete the certificate authority?', 'no')
        ->expectsOutputToContain('Nothing was changed.')
        ->assertSuccessful();

    expect(app(Paths::class)->caCertificate())->toBeFile();
})->with(['rotate', 'remove']);

test('ca without options creates the ca and asks macos to trust it', function () {
    $this->fakeDocker(results: [
        ...mkcertCreatesTheCa(),
        '*verify-cert*' => Process::sequence()->push(Process::result(exitCode: 1))->push(Process::result()),
        ...$this->certificateTools(),
    ]);
    $this->artisan('dockyard:ca', ['--operation' => 'ca'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => ($p->command[0] ?? null) === config('dockyard.mkcert_binary') && in_array('dockyard.invalid', $p->command, true));
    Process::assertRan(fn (PendingProcess $p) => in_array('add-trusted-cert', (array) $p->command, true));
    expect(app(Operations::class)->state(OperationKey::certificateAuthority())->message?->english())->toBe('Certificate authority ready');
});

test('ca leaves the certificate authority alone while the app works on it', function () {
    $this->startOperation(OperationKey::certificateAuthority());

    $this->artisan('dockyard:ca', ['--no-trust' => true])
        ->expectsOutputToContain('Dockyard is already working on the certificate authority. Try again when it finishes.')
        ->assertFailed();

    expect(app(Paths::class)->caCertificate())->not->toBeFile();
});

test('rotating or removing the ca asks before it holds the certificate authority', function (string $action) {
    $this->installCa();
    $this->startOperation(OperationKey::certificateAuthority());

    $this->artisan('dockyard:ca', ['action' => $action])
        ->expectsConfirmation($action === 'rotate' ? 'Renew the certificate authority?' : 'Delete the certificate authority?', 'no')
        ->expectsOutputToContain('Nothing was changed.')
        ->assertSuccessful();
})->with(['rotate', 'remove']);
