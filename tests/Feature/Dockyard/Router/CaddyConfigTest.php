<?php

use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Support\Paths;
use App\Models\Project;

/*
 * The expected files live in tests/Fixtures/caddy. When a change to the
 * generated configuration is intended, update the fixture with it.
 */

beforeEach(function () {
    $this->paths = new Paths($this->projectFolder('home'));
    $this->paths->ensure();
    $this->caddy = new CaddyConfig($this->paths);
    $this->project = new Project(['slug' => 'shop', 'name' => 'shop', 'path' => '/projects/shop']);
});

test('without a local ca the router answers unknown hosts on http only', function () {
    expect($this->caddy->main())->toBe(caddyFixture('main.caddy'));
});

test('without a local ca a site without forced https answers on http only', function () {
    expect($this->caddy->site($this->project, 'shop:80', false))->toBe(caddyFixture('site.caddy'));
});

test('with a local ca caddy signs on demand certificates only for unknown localhost hosts', function () {
    createLocalCa($this->paths);

    expect($this->caddy->main())->toBe(caddyFixture('main-with-ca.caddy'));
});

test('with a local ca a site without forced https also answers https', function () {
    createLocalCa($this->paths);

    expect($this->caddy->site($this->project, 'shop:80', false))->toBe(caddyFixture('site-with-ca.caddy'));
});

test('a secured site redirects to https and extra routes get blocks with the project certificate', function () {
    $routes = ['vite' => ['service' => 'vite', 'upstream' => 'shop-vite:5173']];

    expect($this->caddy->site($this->project, 'shop:80', true, $routes))->toBe(caddyFixture('site-secured-with-route.caddy'));
});

test('applied custom directives are imported before the proxy', function () {
    file_put_contents($this->paths->appliedSite('shop'), "encode gzip\n");

    expect($this->caddy->site($this->project, 'shop:80', false))->toBe(caddyFixture('site-with-custom-directives.caddy'));
});

function caddyFixture(string $name): string
{
    return (string) file_get_contents(dirname(__DIR__, 3)."/Fixtures/caddy/{$name}");
}

function createLocalCa(Paths $paths): void
{
    file_put_contents($paths->caCertificate(), 'cert');
    file_put_contents($paths->caKey(), 'key');
}

test('a site is replaced by a new file, so caddy never reads half of it', function () {
    $this->caddy->write($this->project, 'shop:80', false);
    $file = $this->paths->site('shop');
    $before = fileinode($file);

    $this->caddy->write($this->project, 'shop:8000', false);

    clearstatcache();
    expect(fileinode($file))->not->toBe($before)
        ->and(file_get_contents($file))->toContain('shop:8000');
});
