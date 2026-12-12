<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Settings;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->fakeDocker();
});

test('router up waits for a running teardown', function () {
    $operations = app(Operations::class);
    $this->startOperation(OperationKey::teardown(), OperationLabel::StoppingEverything);
    Sleep::fake();
    Sleep::whenFakingSleep(fn () => $operations->finish(OperationKey::teardown(), true));

    $this->artisan('dockyard:router', ['action' => 'up'])->assertSuccessful();

    Sleep::assertSleptTimes(1);
    $this->assertComposeRan('dockyard', ['up', '-d', '--remove-orphans', 'caddy']);
});

test('router fails on an unknown action without touching the router', function () {
    $this->artisan('dockyard:router', ['action' => 'restart'])
        ->expectsOutputToContain('Unknown action. Use up, down, status, reload or sync.')
        ->assertFailed();

    Process::assertNothingRan();
});

test('every router action says what it did', function (string $action, string $result) {
    $this->artisan('dockyard:router', ['action' => $action])
        ->expectsOutputToContain($result)
        ->assertSuccessful();
})->with([
    'up' => ['up', 'The router is running.'],
    'down' => ['down', 'The router stopped.'],
    'reload' => ['reload', 'Caddy reloaded its configuration.'],
    'sync' => ['sync', 'Router configuration synced.'],
]);

test('router sync says what it covered and what caddy did', function (bool $routerRunning, bool $siteChanged, string $caddy) {
    app(Settings::class)->update(['locale' => 'es']);
    $this->linked('shop', https: false);
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    app(Dockyard::class)->sync();

    if ($siteChanged) {
        unlink(app(Paths::class)->site('shop'));
    }

    $this->fakeDocker(containers: $routerRunning ? ['dockyard' => ['caddy' => 'running']] : []);

    $this->artisan('dockyard:router', ['action' => 'sync'])
        ->expectsOutputToContain('Projects')
        ->expectsOutputToContain('Add-ons')
        ->expectsOutputToContain('Spanish')
        ->expectsOutputToContain($caddy)
        ->assertSuccessful();
})->with([
    'a site changed' => [true, true, '. reloaded'],
    'nothing changed' => [true, false, '. nothing changed, not reloaded'],
    'the router is stopped' => [false, true, '. router stopped, loads it when it starts'],
]);

test('router sync says when caddy rejected the configuration', function () {
    $this->fakeDocker(
        containers: ['dockyard' => ['caddy' => 'running']],
        results: ["*'caddy' 'reload'*" => Process::result(errorOutput: 'Error: adapting config using caddyfile', exitCode: 1)],
    );

    $this->artisan('dockyard:router', ['action' => 'sync'])
        ->expectsOutputToContain('rejected it, keeps the previous one')
        ->expectsOutputToContain('Caddy rejected the new configuration')
        ->assertSuccessful();
});

test('router leaves the router alone while the app works on it', function (string $action) {
    $this->startOperation(OperationKey::router());

    $this->artisan('dockyard:router', ['action' => $action])
        ->expectsOutputToContain('Dockyard is already working on the router. Try again when it finishes.')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('dockyard', (array) $p->command, true));
})->with(['up', 'down', 'reload', 'sync']);

test('router status answers while the app works on the router', function () {
    $this->startOperation(OperationKey::router());

    $this->artisan('dockyard:router')->assertSuccessful();
});
