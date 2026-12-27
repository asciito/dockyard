<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Warnings;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: $this->certificateTools());
});

test('a project starts with its own compose and the dockyard override', function () {
    $path = $this->projectFolder('legacy', ['docker-compose.yml' => "services:\n  app:\n    image: php\n    ports: ['8080:80']\n"]);
    app(Dockyard::class)->link($path, https: false);

    app(Dockyard::class)->start('legacy');

    $this->assertComposeRan('legacy', ['up', '-d', '--remove-orphans'], files: [$path.'/docker-compose.yml', app(Paths::class)->override('legacy')], directory: $path);
});

test('starting a project starts the router when it is not running', function () {
    $this->linked('shop', https: false);
    $this->fakeDocker();

    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('dockyard', ['up', '-d', '--remove-orphans', 'caddy']);
});

test('starting a project leaves a running router alone', function () {
    $this->linked('shop', https: false);

    app(Dockyard::class)->start('shop');

    $this->assertComposeDidntRun('dockyard', 'up');
});

test('starting a project again leaves caddy alone', function () {
    $this->linked('shop', https: false);
    app(Dockyard::class)->start('shop');
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);

    app(Dockyard::class)->start('shop');

    $this->assertCaddyReloaded(0);
});

test('starting a running project with an expired certificate recreates its vite service', function () {
    $path = $this->viteProjectFolder();
    app(Dockyard::class)->link($path, compose: app(Dockyard::class)->draftCompose($path, 'shop'));
    $this->installCertificate();
    $this->travelTo('2127-01-01');
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running'], 'shop' => ['app' => 'running', 'vite' => 'running']], results: $this->certificateTools());

    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--no-deps', '--force-recreate', 'dockyard-node-modules', 'vite']);
});

test('starting a stopped project with an expired certificate leaves vite to compose', function () {
    $path = $this->viteProjectFolder();
    app(Dockyard::class)->link($path, compose: app(Dockyard::class)->draftCompose($path, 'shop'));
    $this->installCertificate();
    $this->travelTo('2127-01-01');

    app(Dockyard::class)->start('shop');

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('--force-recreate', (array) $p->command, true));
});

test('starting a project warns when another server takes its vite port on [::1]', function () {
    $path = $this->viteProjectFolder();
    app(Dockyard::class)->link($path, compose: app(Dockyard::class)->draftCompose($path, 'shop'), https: false);
    $this->host->shouldReceive('listensOnIpv6Loopback')->with(15173)->andReturnTrue();

    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
    expect(inEnglish(app(Warnings::class)->pull()))->toBe(['Another server on this Mac listens on [::1]:15173, the port the Vite dev server of Shop publishes on 127.0.0.1. Browsers try [::1] first, so they may load the assets from that server: stop it or give Vite another port.']);
});

test('starting a project leaves alone a vite port published on every address', function () {
    $compose = "services:\n  web:\n    image: nginx\n    labels: { dockyard.service: 'true' }\n  vite:\n    image: node\n    labels: { dockyard.vite: 'true' }\n    ports: ['5173:5173']\n";
    $this->linked('shop', compose: $compose, https: false);
    $this->host->shouldReceive('listensOnIpv6Loopback')->andReturnTrue();

    app(Dockyard::class)->start('shop');

    expect(inEnglish(app(Warnings::class)->pull()))->toBe([]);
});

test('starting a secured project issues a certificate when it has none, its own expired or for another domain', function (string $slug, Closure $prepare) {
    $this->linked($slug);
    $prepare->call($this);

    app(Dockyard::class)->start($slug);

    Process::assertRan(fn (PendingProcess $p) => in_array(config('dockyard.mkcert_binary'), (array) $p->command, true) && in_array("*.{$slug}.localhost", (array) $p->command, true));
})->with([
    'it has none' => ['shop', fn () => null],
    'its own expired' => ['shop', function () {
        $this->installCertificate();
        $this->travelTo('2127-01-01');
    }],
    'its own is for another domain' => ['api', function () {
        $this->installCertificate('api'); // the fixture is for shop.localhost
    }],
]);

test('starting a secured project keeps a certificate that covers its domain', function () {
    $this->linked('shop');
    $this->installCertificate();

    app(Dockyard::class)->start('shop');

    Process::assertDidntRun(isIssuingShopCertificate(...));
});

test('starting a project without https never issues a certificate', function () {
    $this->linked('shop', https: false);

    app(Dockyard::class)->start('shop');

    Process::assertDidntRun(isIssuingShopCertificate(...));
});

test('a project that compose cannot start fails with the compose error', function () {
    $this->linked('shop', https: false);
    $this->fakeDocker(
        containers: ['dockyard' => ['caddy' => 'running']],
        results: ["*'-p' 'shop'*'up'*" => Process::result(errorOutput: 'Bind for 0.0.0.0:8080 failed: port is already allocated', exitCode: 1)],
    );

    expect(fn () => app(Dockyard::class)->start('shop'))->toThrow(DockyardException::class, 'port is already allocated');
});

test('a cancelled trust dialog leaves the project running with a warning', function () {
    $this->linked('shop');
    $this->installCa();
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [...$this->cancelledTrustDialog(), ...$this->certificateTools()]);

    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
    expect(inEnglish(app(Warnings::class)->pull()))->toBe(['The certificate is ready, but browsers will warn until macOS trusts the local CA. Trusting the certificate authority was cancelled. Retry from Settings → Trust, or run `dockyard ca`.']);
});

test('a project that does not start never asks to trust the ca', function () {
    $this->linked('shop');
    $this->installCa();
    $this->fakeDocker(
        containers: ['dockyard' => ['caddy' => 'running']],
        results: ["*'-p' 'shop'*'up'*" => Process::result(errorOutput: 'port is already allocated', exitCode: 1), ...$this->cancelledTrustDialog(), ...$this->certificateTools()],
    );

    expect(fn () => app(Dockyard::class)->start('shop'))->toThrow(DockyardException::class, 'port is already allocated');

    Process::assertDidntRun(fn (PendingProcess $process) => array_slice((array) $process->command, 0, 2) === ['security', 'add-trusted-cert']);
});

test('a project stops by its compose project name, removing every container of it with their anonymous volumes', function () {
    $this->linked('shop', https: false);
    $this->fakeDocker(containers: ['shop' => ['web' => 'running', 'only-in-the-customization' => 'running']]);

    app(Dockyard::class)->stop('shop');

    Process::assertRan(fn (PendingProcess $process) => array_slice((array) $process->command, 1) === ['rm', '--force', '--volumes', '1', '2']);
    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '10'], files: []);
});

test('a project whose compose file is broken stops by its compose project name alone', function () {
    $path = $this->linked('shop', https: false)->path;
    file_put_contents($path.'/compose.yaml', "services: [\n");
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: ["*'-f'*'down'*" => Process::result(errorOutput: 'yaml: line 2: did not find expected node content', exitCode: 1)]);

    app(Dockyard::class)->stop('shop');

    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '10'], files: []);
});

test('a project whose folder was moved stops by its compose project name alone', function () {
    $project = $this->linkedWithGeneratedCompose('shop');
    File::deleteDirectory($project->path);
    $this->fakeDocker(containers: ['shop' => ['app' => 'running']]);

    app(Dockyard::class)->stop('shop');

    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '10'], files: []);
    Process::assertDidntRun(fn (PendingProcess $process) => $process->path === $project->path);
});

test('a project whose folder was moved is refused before starting, naming the folder', function () {
    $project = $this->linkedWithGeneratedCompose('shop');
    File::deleteDirectory($project->path);

    expect(fn () => app(Dockyard::class)->start('shop'))->toThrow(DockyardException::class, "The folder [{$project->path}] does not exist.");

    $this->assertComposeDidntRun('shop', 'up');
});

test('a project that compose cannot stop fails with the compose error', function () {
    $this->linked('shop', https: false);
    $this->fakeDocker(results: ["*'-p' 'shop'*'down'*" => Process::result(errorOutput: 'container is restarting', exitCode: 1)]);

    expect(fn () => app(Dockyard::class)->stop('shop'))->toThrow(DockyardException::class, 'container is restarting');
});

function isIssuingShopCertificate(PendingProcess $process): bool
{
    return in_array(config('dockyard.mkcert_binary'), (array) $process->command, true) && in_array('*.shop.localhost', (array) $process->command, true);
}

test('a project starts with its own override file, then the dockyard override and the custom one', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services:\n  web:\n    image: nginx\n",
        'compose.override.yml' => "services:\n  web:\n    ports: ['8080:80']\n",
        'docker-compose.override.yml' => "services:\n  ignored:\n    image: busybox\n",
    ]);
    app(Dockyard::class)->link($path, https: false);
    file_put_contents(app(Dockyard::class)->editableOverride('shop'), "services:\n  web:\n    environment:\n      APP_DEBUG: 'true'\n");
    $paths = app(Paths::class);

    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans'], files: [
        "{$path}/compose.yaml",
        "{$path}/compose.override.yml",
        $paths->override('shop'),
        $paths->customOverride('shop'),
    ], directory: $path);
});

test('a project starts with the files COMPOSE_FILE lists in its env file', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services:\n  web:\n    image: nginx\n",
        'compose.override.yml' => "services:\n  web:\n    ports: ['8080:80']\n",
        'docker/base.yml' => "services:\n  web:\n    image: nginx\n",
        'docker/dev.yml' => "services:\n  web:\n    expose: ['80']\n",
        '.env' => "COMPOSE_PATH_SEPARATOR=,\nCOMPOSE_FILE=docker/base.yml,docker/dev.yml,docker/missing.yml\n",
    ]);
    app(Dockyard::class)->link($path, https: false);

    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans'], files: [
        "{$path}/docker/base.yml",
        "{$path}/docker/dev.yml",
        app(Paths::class)->override('shop'),
    ], directory: $path);
});
