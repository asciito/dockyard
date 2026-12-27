<?php

use App\Desktop\ConfirmDialog;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Livewire\MenuBar\Panel;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Native\Desktop\Facades\MenuBar;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('the menu bar lists the router, projects and add ons with their actions', function () {
    $this->linked('shop');
    app(Dockyard::class)->createAddon(AddonType::Redis, ports: ['main' => 16379]);

    $this->get('/menubar')
        ->assertOk()
        ->assertSee('role="menu"', false)
        ->assertSee('Router detenido')
        ->assertSee('shop<span class="sr-only">, Detenido</span>', false)
        ->assertSee('aria-label="Iniciar shop"', false)
        ->assertSee('aria-label="Detalles de shop"', false)
        ->assertSee('Redis :16379')
        ->assertSee('aria-label="Iniciar redis"', false)
        ->assertSee('Detener todo');
});

test('with a database that cannot be read the menu bar only opens the app and quits', function () {
    $this->unreadableRegistryDatabase();

    $this->get('/menubar')
        ->assertOk()
        ->assertSee('No se puede leer la base')
        ->assertSee('Abrir Dockyard…')
        ->assertSee('Salir')
        ->assertDontSee('Proyectos')
        ->assertDontSee('Ajustes…');
});

test('toggling an add on id that is a path does nothing', function () {
    $this->linked('shop');

    Livewire::test(Panel::class)->call('toggleAddon', '../services/shop');

    expect(glob(app(Paths::class)->state().'/*'))->toBe([]);
});

test('stopping everything from the menu bar asks the system dialog first', function (bool $confirmed) {
    test()->mock(ConfirmDialog::class)
        ->shouldReceive('confirm')
        ->once()
        ->with('¿Detener todo?', Mockery::on(fn (string $text) => str_contains($text, 'los complementos y el router')), 'Detener todo')
        ->andReturn($confirmed);

    Livewire::test(Panel::class)->call('teardown');

    expect(app(Operations::class)->running(OperationKey::teardown()))->toBe($confirmed);
})->with(['confirmed' => true, 'cancelled' => false]);

test('fitting the panel outside the app does not resize the menu bar', function () {
    MenuBar::shouldReceive('resize')->never();

    Livewire::test(Panel::class)->call('fit', 300)->assertOk();
});

test('an add on opens on its page in the main window', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis);

    Livewire::test(Panel::class)
        ->call('openAddon', 'redis')
        ->assertRedirect(route('addons.index', ['addon' => 'redis']));
});

test('the main window opens on the page the row names', function () {
    Livewire::test(Panel::class)
        ->call('openApp', 'settings')
        ->assertRedirect(route('settings'));
});

test('quitting from the menu bar shows the progress', function () {
    $this->insideNativeApp();
    $this->linked('shop');
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']]);
    MenuBar::shouldReceive('label')->once()->with('Saliendo…');

    Livewire::test(Panel::class)
        ->call('quit')
        ->assertSee('Deteniendo todo y saliendo…');
});

test('while the launch gets docker ready the header says its step', function () {
    $this->fakeDocker(results: ["*'version' '--format'*" => Process::result(exitCode: 1)]);
    $this->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    app(Operations::class)->step(OperationKey::launch(), new Message('Starting the Dockyard machine…'));

    Livewire::test(Panel::class)
        ->assertSee('Iniciando la máquina de Dockyard…')
        ->assertDontSee('Docker no responde');
});

test('the router toggle stops a running router and starts a stopped one', function (array $containers, string $direction) {
    $this->fakeDocker(containers: $containers, results: $this->operationLaunches());

    Livewire::test(Panel::class)->call('toggleRouter');

    $this->assertOperationLaunched(OperationKey::router(), ['dockyard:router', $direction]);
})->with([
    'running' => [['dockyard' => ['caddy' => 'running']], 'down'],
    'down' => [[], 'up'],
]);

test('the project toggle stops a running project and starts a stopped one', function (array $containers, string $command) {
    $this->fakeDocker(containers: $containers, results: $this->operationLaunches());
    $this->linked('shop');

    Livewire::test(Panel::class)->call('toggleProject', 'shop');

    $this->assertOperationLaunched(OperationKey::project('shop'), [$command, '--', 'shop']);
})->with([
    'running' => [['shop' => ['web' => 'running']], 'dockyard:down'],
    'down' => [[], 'dockyard:up'],
]);

test('the add-on toggle stops a running add-on and starts a stopped one', function (array $containers, string $action) {
    app(Dockyard::class)->createAddon(AddonType::Redis);
    $this->fakeDocker(containers: $containers, results: $this->operationLaunches());
    app(Docker::class)->forgetCache();

    Livewire::test(Panel::class)->call('toggleAddon', 'redis');

    $this->assertOperationLaunched(OperationKey::addon('redis'), ['dockyard:addon', '--', $action, 'redis']);
})->with([
    'running' => [['dockyard-addon-redis' => ['redis' => 'running']], 'down'],
    'down' => [[], 'up'],
]);

test('the toggles of a project or add-on that does not exist launch nothing', function (string $action) {
    Livewire::test(Panel::class)->call($action, 'ghost');

    $this->assertOperationNotLaunched();
})->with(['toggleProject', 'toggleAddon']);

test('a project opens on its page in the main window', function () {
    $this->linked('shop');

    Livewire::test(Panel::class)
        ->call('openProject', 'shop')
        ->assertRedirect(route('projects.show', 'shop'));
});

test('a project that does not exist opens nothing', function () {
    Livewire::test(Panel::class)->call('openProject', 'ghost')->assertNoRedirect();
});

test('the row of a project says how many services the user stopped', function () {
    $this->fakeDocker(['shop' => ['web' => 'running', 'db' => 'exited']]);
    $this->linked('shop')->services()->where('name', 'db')->update(['stopped_by_user' => true]);

    Livewire::test(Panel::class)
        ->assertSee('shop<span class="sr-only">, En ejecución</span>', false)
        ->assertSee('1 detenido por ti');
});

test('what keeps restarting says so in its row and can be stopped', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'redis');
    $this->fakeDocker(['shop' => ['web' => 'restarting'], 'dockyard-addon-redis' => ['redis' => 'restarting']], $this->operationLaunches());
    app(Docker::class)->forgetCache();
    $this->linked('shop');

    Livewire::test(Panel::class)
        ->assertSee('· 1 se reinicia en bucle')
        ->assertSee('· Se reinicia en bucle')
        ->call('toggleAddon', 'redis');

    $this->assertOperationLaunched(OperationKey::addon('redis'), ['dockyard:addon', '--', 'down', 'redis']);
});
