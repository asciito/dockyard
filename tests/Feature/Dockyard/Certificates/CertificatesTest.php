<?php

use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use App\Models\Project;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

/*
 * tests/Fixtures/certs holds a test CA and a certificate it signed for
 * shop.localhost and *.shop.localhost, valid until November 2126.
 */

beforeEach(function () {
    $this->fakeDocker(results: $this->certificateTools());
    app(Paths::class)->ensure();
    $this->shop = Project::factory()->make(['slug' => 'shop', 'name' => 'shop', 'path' => '/projects/shop']);
});

test('a project without a certificate has no certificate info', function () {
    expect(app(Certificates::class)->info('shop'))->toBeNull();
});

test('a certificate without its key does not count', function () {
    copy(certificateFixture('shop.pem'), app(Paths::class)->certificate('shop'));

    expect(app(Certificates::class)->exists('shop'))->toBeFalse();
    expect(app(Certificates::class)->info('shop'))->toBeNull();
});

test('the certificate info lists its domains, expiry and issuer', function () {
    $this->installCertificate();

    $info = app(Certificates::class)->info('shop');

    expect($info['domains'])->toBe(['shop.localhost', '*.shop.localhost']);
    expect($info['expires_at']->toDateString())->toBe('2126-11-10');
    expect($info['issuer'])->toBe('Dockyard Tests CA');
    expect($info['expired'])->toBeFalse();
});

test('a file that is not a certificate has no certificate info', function () {
    $this->installCertificate();
    file_put_contents(app(Paths::class)->certificate('shop'), 'not a certificate');

    expect(app(Certificates::class)->info('shop'))->toBeNull();
});

test('a valid certificate for the domain covers the project', function () {
    $this->installCertificate();

    expect(app(Certificates::class)->covers($this->shop))->toBeTrue();
});

test('a certificate for another domain does not cover the project', function () {
    $api = $this->linked('api');
    $this->installCertificate('api'); // the fixture is for shop.localhost

    expect(app(Certificates::class)->covers($api))->toBeFalse();
});

test('an expired certificate does not cover the project', function () {
    $this->installCertificate();
    $this->travelTo('2127-01-01');

    expect(app(Certificates::class)->info('shop')['expired'])->toBeTrue();
    expect(app(Certificates::class)->covers($this->shop))->toBeFalse();
});

test('issuing runs the mkcert of the mac for the domain and its subdomains', function () {
    $paths = app(Paths::class);

    app(Certificates::class)->issue($this->shop);

    Process::assertRan(fn (PendingProcess $p) => $p->command === [config('dockyard.mkcert_binary'), '-cert-file', $paths->certificate('shop'), '-key-file', $paths->certificateKey('shop'), 'shop.localhost', '*.shop.localhost']);
});

test('mkcert uses the ca of the dockyard home, whatever trust stores the environment names', function () {
    app(Certificates::class)->issue($this->shop);

    Process::assertRan(fn (PendingProcess $p) => $p->environment['CAROOT'] === app(Paths::class)->caRoot()
        && $p->environment['TRUST_STORES'] === false
        && str_starts_with($p->environment['PATH'], '/opt/homebrew/bin:'));
});

test('a certificate mkcert cannot issue fails with its error', function () {
    $this->fakeDocker(results: [$this->mkcertCommand() => Process::result(errorOutput: 'ERROR: failed to save certificate', exitCode: 1)]);

    expect(fn () => app(Certificates::class)->issue($this->shop))->toThrow(DockyardException::class, 'ERROR: failed to save certificate');
});

test('mkcert that does not finish in time is reported as a failure', function () {
    $this->fakeDocker(results: [$this->mkcertCommand() => $this->timesOut()]);

    expect(fn () => app(Certificates::class)->issue($this->shop))
        ->toThrow(DockyardException::class, 'did not finish within 120 seconds. Is mkcert responding?');
});

test('without mkcert installed issuing says how to install it', function () {
    config(['dockyard.mkcert_binary' => null, 'dockyard.search_paths' => []]);
    app()->forgetInstance(Certificates::class);

    expect(fn () => app(Certificates::class)->issue($this->shop))->toThrow(DockyardException::class, 'brew install mkcert nss');
    Process::assertNothingRan();
});

test('firefox trusts the ca through mkcert with only its own store', function () {
    app(Certificates::class)->trustInFirefox();
    app(Certificates::class)->untrustInFirefox();

    Process::assertRan(fn (PendingProcess $p) => $p->command === [config('dockyard.mkcert_binary'), '-install'] && $p->environment['TRUST_STORES'] === 'nss');
    Process::assertRan(fn (PendingProcess $p) => $p->command === [config('dockyard.mkcert_binary'), '-uninstall'] && $p->environment['TRUST_STORES'] === 'nss');
});

test('deleting removes the certificate and its key', function () {
    $this->installCertificate();

    app(Certificates::class)->delete('shop');

    expect(app(Paths::class)->certificate('shop'))->not->toBeFile();
    expect(app(Paths::class)->certificateKey('shop'))->not->toBeFile();
});

test('the ca fingerprint is the uppercase sha-1 that macos shows', function () {
    copy(certificateFixture('rootCA.pem'), app(Paths::class)->caCertificate());
    file_put_contents(app(Paths::class)->caKey(), 'key');

    expect(app(Certificates::class)->caFingerprint())->toBe('23EFD8B7E9B3D21D024B3E58D05689040E67AE05');
});

test('there is no ca fingerprint before the ca exists', function () {
    expect(app(Certificates::class)->caFingerprint())->toBeNull();
});

test('ensuring the ca has mkcert create it with a throwaway certificate inside the dockyard home that it then deletes', function () {
    $throwaway = null;
    $this->fakeDocker(results: [$this->mkcertCommand() => function (PendingProcess $p) use (&$throwaway) {
        $throwaway = dirname($p->command[2]);
        file_put_contents($p->command[2], 'cert');

        return Process::result();
    }]);

    app(Certificates::class)->ensureCa();

    Process::assertRan(fn (PendingProcess $p) => $p->command === [config('dockyard.mkcert_binary'), '-cert-file', "{$throwaway}/bootstrap.pem", '-key-file', "{$throwaway}/bootstrap-key.pem", 'dockyard.invalid']);
    expect($throwaway)->toStartWith(app(Paths::class)->temporary().'/')
        ->and($throwaway)->not->toBeDirectory();
});

test('ensuring an existing ca runs nothing', function () {
    $this->installCa();

    app(Certificates::class)->ensureCa();

    Process::assertNothingRan();
});

test('ensuring the ca while another process creates it waits and runs nothing', function () {
    $other = FileLock::acquire(app(Paths::class)->caLock());
    Sleep::fake();
    Sleep::whenFakingSleep(function () use (&$other): void {
        $this->installCa();
        $other?->release();
        $other = null;
    });

    app(Certificates::class)->ensureCa();

    Process::assertNothingRan();
});

test('a certificate asked for while another process creates the ca waits for that ca', function () {
    $events = [];
    $other = FileLock::acquire(app(Paths::class)->caLock());
    Sleep::fake();
    Sleep::whenFakingSleep(function () use (&$other, &$events): void {
        if ($other !== null) {
            $this->installCa();
            $events[] = 'ca created';
            $other->release();
            $other = null;
        }
    });
    $this->fakeDocker(results: [$this->mkcertCommand() => function () use (&$events) {
        $events[] = 'mkcert';

        return Process::result();
    }]);

    app(Certificates::class)->issue($this->shop);

    expect($events)->toBe(['ca created', 'mkcert']);
});

test('a certificate gives up when another process still creates the ca after the wait', function () {
    $other = FileLock::acquire(app(Paths::class)->caLock());
    Sleep::fake();
    Sleep::whenFakingSleep(fn () => $this->travel(1)->hours());

    expect(fn () => app(Certificates::class)->issue($this->shop))
        ->toThrow(DockyardException::class, Operations::busy()->english());

    Process::assertNothingRan();
    $other?->release();
});

test('a certificate asked for after the wait uses the ca another process created meanwhile', function () {
    $other = FileLock::acquire(app(Paths::class)->caLock());
    Sleep::fake();
    Sleep::whenFakingSleep(function (): void {
        $this->installCa();
        $this->travel(1)->hours();
    });

    app(Certificates::class)->issue($this->shop);

    Process::assertRan(fn (PendingProcess $p) => in_array('-cert-file', $p->command, true));
    $other?->release();
});

test('a ca without its key does not count as created', function () {
    copy(certificateFixture('rootCA.pem'), app(Paths::class)->caCertificate());

    expect(app(Certificates::class)->caExists())->toBeFalse()
        ->and(app(CaddyConfig::class)->hasCa())->toBeFalse();
});

function certificateFixture(string $name): string
{
    return dirname(__DIR__, 3)."/Fixtures/certs/{$name}";
}
