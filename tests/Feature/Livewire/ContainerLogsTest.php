<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Livewire\ContainerLogs;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker();
});

test('the container logs of a project load on their own', function () {
    $this->linked('shop');
    $this->fakeDocker(results: ["*'logs'*" => Process::result('shop-web-1  | GET / 200')]);

    Livewire::withoutLazyLoading()
        ->test(ContainerLogs::class, ['project' => 'shop', 'label' => 'Logs de shop'])
        ->assertSee('| GET / 200')
        ->assertSee('En vivo');

    $this->assertComposeRan('shop', ['logs', '--tail', '300', '--no-color', '--timestamps'], files: []);
});

test('the container logs of an add on load on their own', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $this->fakeDocker(results: ["*'logs'*" => Process::result('cache-1  | Ready to accept connections')]);

    Livewire::withoutLazyLoading()
        ->test(ContainerLogs::class, ['addon' => 'cache', 'maxHeight' => 'md'])
        ->assertSee('| Ready to accept connections');

    $this->assertComposeRan('dockyard-addon-cache', ['logs', '--tail', '300', '--no-color', '--timestamps'], files: []);
});

test('each poll reads the latest lines again', function () {
    $this->linked('shop');
    $component = Livewire::withoutLazyLoading()->test(ContainerLogs::class, ['project' => 'shop']);
    $this->fakeDocker(results: ["*'logs'*" => Process::result('shop-web-1  | GET /later 200')]);

    $component->call('follow')->assertSee('| GET /later 200');
});

test('a paused log reads nothing until it follows again', function () {
    $this->linked('shop');
    $component = Livewire::withoutLazyLoading()->test(ContainerLogs::class, ['project' => 'shop']);
    $component->set('paused', true);
    $this->fakeDocker();

    $component->call('follow');

    $this->assertComposeDidntRun('shop', 'logs');
});

test('without container logs the log says so', function () {
    $this->linked('shop');

    Livewire::withoutLazyLoading()
        ->test(ContainerLogs::class, ['project' => 'shop'])
        ->assertSee('Aún no hay registros.');
});

test('the container logs wait for their tab behind a placeholder', function () {
    $this->linked('shop');

    Livewire::test(ContainerLogs::class, ['project' => 'shop'])->assertSeeHtml('aria-busy="true"');

    $this->assertComposeDidntRun('shop', 'logs');
});

test('the router logs are caddy\'s', function () {
    $this->fakeDocker(results: ["*'logs'*" => Process::result('dial tcp: connection refused')]);

    Livewire::withoutLazyLoading()
        ->test(ContainerLogs::class, ['router' => true])
        ->assertSee('dial tcp: connection');

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, -4) === ['logs', '--tail', '300', 'dockyard-caddy']);
});

test('the router logs read as text, not as caddy\'s json', function () {
    $event = json_encode(['level' => 'info', 'ts' => 1765216311.5, 'logger' => 'tls.obtain', 'msg' => 'certificate obtained successfully', 'identifier' => 'shop.localhost']);
    $this->fakeDocker(results: ["*'logs'*" => Process::result(errorOutput: $event)]);

    Livewire::withoutLazyLoading()
        ->test(ContainerLogs::class, ['router' => true])
        ->assertSee('tls.obtain')
        ->assertSee('certificate obtained successfully')
        ->assertDontSee('"msg"', false);
});

test('logs that cannot be read show it in their place, without polling, and retry', function () {
    config(['app.debug' => false]);
    Exceptions::fake();
    $this->linked('shop');
    $this->fakeDocker(results: ["*'logs'*" => fn () => throw new RuntimeException('docker: secret failure')]);

    $component = Livewire::withoutLazyLoading()
        ->test(ContainerLogs::class, ['project' => 'shop'])
        ->assertSee('No se pudieron leer los logs')
        ->assertSee('Reintentar')
        ->assertDontSee('secret failure')
        ->assertDontSeeHtml('wire:poll');

    Exceptions::assertReported(RuntimeException::class);

    $this->fakeDocker(results: ["*'logs'*" => Process::result('shop-web-1  | GET /back 200')]);

    $component->call('follow')->assertSee('| GET /back 200')->assertSeeHtml('wire:poll');
});

test('the container logs of a project come in time order across its containers', function () {
    $this->linked('shop');
    $this->fakeDocker(results: ["*'logs'*" => Process::result("shop-web-1     | 2026-12-12T03:41:05.000000000Z GET / 200\nshop-worker-1  | 2026-12-12T03:40:43.000000000Z worker started")]);

    Livewire::withoutLazyLoading()
        ->test(ContainerLogs::class, ['project' => 'shop'])
        ->assertSeeInOrder(['worker started', 'GET / 200']);
});
