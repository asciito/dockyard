<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Stubs;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->fakeDocker();
});

/**
 * Publish the stubs and replace $search by $replacement in the router's
 * $name, as the user would.
 */
function editRouterStub(string $name, string $search, string $replacement): void
{
    app(Stubs::class)->publish();
    $stub = app(Paths::class)->stub("router/{$name}");
    file_put_contents($stub, str_replace($search, $replacement, file_get_contents($stub)));
}

/**
 * The hash of what the snapshot image is built from, given its Dockerfile.
 */
function snapshotInputs(string $dockerfile): string
{
    $copied = array_map(fn (string $name) => file_get_contents(resource_path("router/snapshot/{$name}")), ['package.json', 'package-lock.json', 'snapshot.mjs']);

    return hash('sha256', implode("\0", [$dockerfile, ...$copied]));
}

// A difference here, even in a space, is a file that changes on every Mac with
// an update; in the Dockerfile, it also builds the snapshot image again.
test('the compose file and the snapshot dockerfile are, byte for byte, the expected ones', function (array $settings, string $expected) {
    config(['dockyard.images.caddy' => 'caddy:2.11.9-alpine', 'dockyard.images.node' => 'node:24.23.0-slim']);
    app(Dockyard::class)->updateSettings($settings);
    $paths = app(Paths::class);
    $dockerfile = file_get_contents(base_path('tests/Fixtures/router/snapshot.Dockerfile'));
    $compose = file_get_contents(base_path("tests/Fixtures/router/{$expected}"));

    app(Router::class)->writeFiles();

    expect(file_get_contents($paths->snapshotDockerfile()))->toBe($dockerfile)
        ->and(file_get_contents($paths->routerCompose()))->toBe(str_replace('%inputs%', snapshotInputs($dockerfile), $compose));
})->with([
    'by default' => [[], 'compose.yml'],
    'exposed to the network, on another port' => [['expose_to_network' => true, 'http_port' => 8080], 'compose-exposed.yml'],
]);

test('an edited dockerfile stub builds the snapshot image again', function () {
    editRouterStub('snapshot.Dockerfile.stub', "WORKDIR /opt/snapshot\n", "RUN apt-get install -y fonts-noto\nWORKDIR /opt/snapshot\n");
    $paths = app(Paths::class);

    app(Router::class)->writeFiles();

    $dockerfile = file_get_contents($paths->snapshotDockerfile());
    expect($dockerfile)->toContain('fonts-noto')
        ->and(Yaml::parseFile($paths->routerCompose())['services']['snapshot']['build']['labels'])->toBe(['dev.dockyard.inputs' => snapshotInputs($dockerfile)]);
});

// The Dockerfile Dockyard shipped until it built on Node, with a line of the user's.
test('a dockerfile stub edited while it built on the playwright image keeps that image, in the version of the lockfile', function () {
    app(Stubs::class)->publish();
    file_put_contents(app(Paths::class)->stub('router/snapshot.Dockerfile.stub'), "FROM {{ playwright_image }}\nRUN apt-get install -y fonts-noto\nWORKDIR /opt/snapshot\n");

    app(Router::class)->writeFiles();

    $lock = json_decode(file_get_contents(resource_path('router/snapshot/package-lock.json')), true);
    expect(file_get_contents(app(Paths::class)->snapshotDockerfile()))
        ->toBe("FROM mcr.microsoft.com/playwright:v{$lock['packages']['node_modules/playwright-core']['version']}-noble\nRUN apt-get install -y fonts-noto\nWORKDIR /opt/snapshot\n");
});

test('with a broken stub the router is not started, its files stay as they were and it can still be stopped', function () {
    $paths = app(Paths::class);
    $router = app(Router::class);
    $router->writeFiles();
    $files = [$paths->routerCompose(), $paths->snapshotDockerfile(), $paths->caddyfile()];
    $before = array_map(file_get_contents(...), $files);
    // The Dockerfile and the Caddyfile have changes to write, and only the compose file is broken.
    editRouterStub('snapshot.Dockerfile.stub', 'WORKDIR', "USER root\nWORKDIR");
    editRouterStub('compose.stub', '{{ ports }}', '- "80:80"');
    $this->installCa();

    expect(fn () => $router->up())->toThrow(DockyardException::class, 'router/compose.stub] cannot be used: it lacks {{ ports }}.')
        ->and(array_map(file_get_contents(...), $files))->toBe($before);
    Process::assertNothingRan();

    $router->down();

    $this->assertComposeRan('dockyard', ['down', '--remove-orphans', '--timeout', '3']);
});
