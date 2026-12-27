<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Warnings;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->fakeDocker(results: $this->certificateTools());
});

test('a laravel project without https does not hand its certificate to vite', function () {
    $dockyard = app(Dockyard::class);
    $path = $this->viteProjectFolder();

    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);

    expect(file_get_contents(app(Paths::class)->override('shop')))->not->toContain('VITE_DEV_SERVER_CERT');
});

test('securing a laravel project serves vite with its certificate on the site domain', function () {
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    $path = $this->viteProjectFolder();
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);
    $this->installCertificate();

    $dockyard->secure('shop');

    $services = Yaml::parseFile($paths->override('shop'))['services'];
    expect($services['vite']['environment']['APP_URL'])->toBe('https://shop.localhost');
    expect($services['vite']['environment']['VITE_DEV_SERVER_CERT'])->toBe('/dockyard/tls/cert.pem');
    expect($services['vite']['extra_hosts'])->toBe(['shop.localhost:0.0.0.0']);
    expect($services['vite']['volumes'])->toContain($paths->certificateKey('shop').':/dockyard/tls/key.pem:ro');
    expect($services['vite']['volumes'])->toContain($paths->shellProfile().':/etc/profile.d/dockyard.sh:ro');
    expect($services['app']['environment'])->toBe(['HTTPS' => 'on']);
});

test('securing a running laravel project recreates its vite service, once node_modules is of the user of this Mac', function () {
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    $path = $this->viteProjectFolder();
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);
    $this->installCertificate();
    $this->fakeDocker(containers: ['shop' => ['vite' => 'running']], results: $this->certificateTools());

    $dockyard->secure('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--no-deps', '--force-recreate', 'dockyard-node-modules', 'vite']);
});

test('securing a running project with its own compose recreates only its vite service', function () {
    $this->linked('shop', "services:\n  web:\n    image: nginx\n    ports: ['8080:80']\n  vite:\n    image: node:24\n    labels: { dockyard.vite: 'true' }\n");
    $this->installCertificate();
    $this->fakeDocker(containers: ['shop' => ['web' => 'running', 'vite' => 'running']], results: $this->certificateTools());

    app(Dockyard::class)->secure('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--no-deps', '--force-recreate', 'vite']);
});

test('changing the https of a running laravel project gives its web service the new scheme, and leaves the rest alone', function (string $action, ?array $environment) {
    $dockyard = app(Dockyard::class);
    $path = $this->viteProjectFolder();
    $this->installCertificate();
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: $action === 'unsecure');
    $this->fakeDocker(containers: ['shop' => ['app' => 'running', 'queue' => 'running']], results: $this->certificateTools());

    $dockyard->{$action}('shop');

    expect(Yaml::parseFile(app(Paths::class)->override('shop'))['services']['app']['environment'] ?? null)->toBe($environment);
    $this->assertComposeRan('shop', ['up', '-d', '--no-deps', 'app']);
})->with([
    'on' => ['secure', ['HTTPS' => 'on']],
    'off' => ['unsecure', null],
]);

test('securing a project that is not laravel leaves its web service alone', function () {
    $this->linked('shop');
    $this->installCertificate();
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: $this->certificateTools());

    app(Dockyard::class)->secure('shop');

    expect(file_get_contents(app(Paths::class)->override('shop')))->not->toContain('HTTPS');
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('--no-deps', (array) $p->command, true));
});

test('a web service that cannot be recreated leaves https on with a warning', function () {
    $dockyard = app(Dockyard::class);
    $path = $this->viteProjectFolder();
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);
    $this->installCertificate();
    $this->fakeDocker(
        containers: ['shop' => ['app' => 'running']],
        results: ["*'--no-deps'*" => Process::result(errorOutput: 'no space left on device', exitCode: 1), ...$this->certificateTools()],
    );

    $dockyard->secure('shop');

    expect($dockyard->project('shop')->https)->toBeTrue();
    expect(inEnglish(app(Warnings::class)->pull()))->toContain("The service app of Shop could not be recreated, so it keeps writing its links with the previous scheme until the project restarts:\nno space left on device");
});

test('securing a project leaves a stopped vite service stopped', function () {
    $dockyard = app(Dockyard::class);
    $path = $this->viteProjectFolder();
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);
    $this->installCertificate();
    $this->fakeDocker(containers: ['shop' => ['app' => 'running', 'vite' => 'exited']], results: $this->certificateTools());

    $dockyard->secure('shop');

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('--force-recreate', (array) $p->command, true));
});

test('a vite service that cannot be recreated leaves https on with a warning', function () {
    $dockyard = app(Dockyard::class);
    $path = $this->viteProjectFolder();
    $dockyard->link($path, compose: $dockyard->draftCompose($path, 'shop'), https: false);
    $this->installCertificate();
    $this->fakeDocker(
        containers: ['shop' => ['app' => 'running', 'vite' => 'running']],
        results: ["*'--force-recreate'*" => Process::result(errorOutput: 'no space left on device', exitCode: 1), ...$this->certificateTools()],
    );

    $dockyard->secure('shop');

    expect($dockyard->project('shop')->https)->toBeTrue();
    expect(inEnglish(app(Warnings::class)->pull()))->toContain("The Vite dev server of Shop (vite) could not be restarted, so it keeps its previous certificate until the project restarts:\nno space left on device");
});

test('enabling https asks macos to trust the ca only while it is untrusted', function () {
    $dockyard = app(Dockyard::class);
    $this->linked('shop');
    $this->installCa();
    $this->fakeDocker(results: [
        '*verify-cert*' => Process::sequence()->push(Process::result(exitCode: 1))->push(Process::result())->push(Process::result()),
        ...$this->certificateTools(),
    ]);
    $prompted = fn (PendingProcess $p) => is_array($p->command) && array_slice($p->command, 0, 2) === ['security', 'add-trusted-cert'];

    $dockyard->secure('shop');
    $dockyard->secure('shop');

    Process::assertRanTimes($prompted, 1);
});

test('untrusting the ca deletes it from the login keychain by its own fingerprint', function () {
    $paths = app(Paths::class);
    $paths->ensure();
    copy(dirname(__DIR__, 2).'/Fixtures/certs/rootCA.pem', $paths->caCertificate());
    file_put_contents($paths->caKey(), 'key');
    $this->setHostEnvironment(['HOME' => '/Users/jane']);

    app(Dockyard::class)->untrustCa();

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['security', 'delete-certificate', '-Z', '23EFD8B7E9B3D21D024B3E58D05689040E67AE05', '/Users/jane/Library/Keychains/login.keychain-db']);
});

test('unsecuring a project serves it on plain http', function () {
    $this->linked('shop');
    $this->installCertificate();

    $project = app(Dockyard::class)->unsecure('shop');

    expect($project->https)->toBeFalse();
    expect(app(Dockyard::class)->project('shop')->https)->toBeFalse();
    expect(file_get_contents(app(Paths::class)->site('shop')))->not->toContain('redir https://');
});

test('regenerating the certificate of a secured project issues a new one and reloads caddy though the site stays the same', function () {
    $this->linked('shop');
    $this->installCertificate();
    app(Dockyard::class)->secure('shop');
    $site = file_get_contents(app(Paths::class)->site('shop'));
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: $this->certificateTools());

    app(Dockyard::class)->regenerateCertificate('shop');

    Process::assertRan(fn (PendingProcess $p) => $p->command === [config('dockyard.mkcert_binary'), '-cert-file', app(Paths::class)->certificate('shop'), '-key-file', app(Paths::class)->certificateKey('shop'), 'shop.localhost', '*.shop.localhost']);
    expect(file_get_contents(app(Paths::class)->site('shop')))->toBe($site);
    $this->assertCaddyReloaded(1);
});

test('regenerating the certificate of a project without https only removes it', function () {
    $this->linked('shop', https: false);
    $this->installCertificate();

    app(Dockyard::class)->regenerateCertificate('shop');

    expect(app(Paths::class)->certificate('shop'))->not->toBeFile();
    Process::assertDidntRun(fn (PendingProcess $p) => in_array(config('dockyard.mkcert_binary'), (array) $p->command, true));
});

test('a cancelled trust dialog leaves https on with a warning that says how to retry', function () {
    $this->linked('shop', https: false);
    $this->installCa();
    $this->fakeDocker(results: [...$this->cancelledTrustDialog(), ...$this->certificateTools()]);

    app(Dockyard::class)->secure('shop');

    expect(app(Dockyard::class)->project('shop')->https)->toBeTrue();
    expect(inEnglish(app(Warnings::class)->pull()))->toBe(['The certificate is ready, but browsers will warn until macOS trusts the local CA. Trusting the certificate authority was cancelled. Retry from Settings → Trust, or run `dockyard ca`.']);
});

test('a failed reissue keeps the old certificate and the site on https', function () {
    $this->linked('shop');
    $this->installCertificate();
    app(Dockyard::class)->secure('shop');
    $this->fakeDocker(results: ['*-cert-file*' => Process::result(errorOutput: 'mkcert: cannot write', exitCode: 1), ...$this->certificateTools()]);

    expect(fn () => app(Dockyard::class)->regenerateCertificate('shop'))->toThrow(DockyardException::class, 'mkcert: cannot write');

    expect(app(Paths::class)->certificate('shop'))->toBeFile();
    expect(file_get_contents(app(Paths::class)->site('shop')))->toContain('tls /certs/shop.pem');
});

test('a failed reissue rewrites a site whose certificate is gone', function () {
    $this->linked('shop');
    $this->installCertificate();
    app(Dockyard::class)->secure('shop');
    unlink(app(Paths::class)->certificate('shop'));
    $this->fakeDocker(results: ['*-cert-file*' => Process::result(errorOutput: 'mkcert: cannot write', exitCode: 1), ...$this->certificateTools()]);

    expect(fn () => app(Dockyard::class)->regenerateCertificate('shop'))->toThrow(DockyardException::class);

    expect(file_get_contents(app(Paths::class)->site('shop')))->not->toContain('tls /certs/shop.pem');
});

test('a project whose certificate cannot be issued stays on http', function () {
    $this->linked('shop', https: false);
    $this->fakeDocker(results: ['*-cert-file*' => Process::result(errorOutput: 'mkcert: cannot write', exitCode: 1)]);

    expect(fn () => app(Dockyard::class)->secure('shop'))->toThrow(DockyardException::class);

    expect(app(Dockyard::class)->project('shop')->https)->toBeFalse();
});
