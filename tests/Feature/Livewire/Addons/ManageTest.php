<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Livewire\Addons\Index;
use App\Livewire\Addons\Manage;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('the panel opens on the connection section', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');

    Livewire::test(Manage::class, ['addon' => 'main-db'])
        ->assertSet('panel', 'connection')
        ->assertSeeHtml('wire:name="addons.manage.connection"');
});

test('an unknown section shows the connection', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');

    Livewire::withQueryParams(['panel' => 'nope'])
        ->test(Manage::class, ['addon' => 'main-db'])
        ->assertSet('panel', 'connection');
});

test('removing a database with its data closes the panel', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');

    Livewire::test(Manage::class, ['addon' => 'main-db'])
        ->assertSee('¿Eliminar main-db?')
        ->set('confirmingRemove', true)
        ->set('purge', true)
        ->call('remove')
        ->assertSet('confirmingRemove', false)
        ->assertSet('open', false)
        ->assertDispatched(Manage::CLOSED)
        ->assertDispatched(Index::CHANGED);

    $this->assertOperationLaunched(OperationKey::addon('main-db'), ['dockyard:addon', '--purge', '--', 'remove', 'main-db']);
    $this->assertComposeDidntRun('dockyard-addon-main-db');
});

test('closing the panel leaves the first section in the address', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    Livewire::test(Manage::class, ['addon' => 'cache'])
        ->set('panel', 'logs')
        ->set('open', false)
        ->assertSet('panel', 'connection')
        ->assertDispatched(Manage::CLOSED);
});

test('the panel closes once its add-on is gone', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $component = Livewire::test(Manage::class, ['addon' => 'cache']);
    app(Dockyard::class)->removeAddon('cache');

    $component->call('start')->assertOk()->assertDispatched(Manage::CLOSED);

    $this->assertOperationNotLaunched();
});

test('a running operation of an add on can be cancelled from its panel', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $key = OperationKey::addon('cache');
    $this->cancellableOperation($key);

    Livewire::test(Manage::class, ['addon' => 'cache'])
        ->assertSee('Cancelar operación')
        ->set('confirmingCancel', true)
        ->call('cancelOperation')
        ->assertSee('Cancelada');

    expect(app(Operations::class)->state($key)->cancelled)->toBeTrue();
});

test('cancelling the operation of an add-on is confirmed with the words a project uses', function () {
    app()->setLocale('en');
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $this->startOperation(OperationKey::addon('cache'));

    Livewire::test(Manage::class, ['addon' => 'cache'])
        ->assertSee('Afterwards you can start or stop cache again.');
});

test('every section the panel mounts is told whether the add-on is busy', function () {
    // $busy is reactive in every section: one the panel mounts without it
    // gets null on the next render of the panel, and its next request fails.
    $view = file_get_contents(resource_path('views/livewire/addons/manage.blade.php'));
    preg_match_all('/<livewire:addons\.manage\.[a-z-]+.*?\/>/s', $view, $tags);

    expect($tags[0])->not->toBeEmpty()->each->toContain(':busy="$busy"');
});

test('the lifecycle buttons of the add-on panel launch their command as an operation', function (string $action, string $command) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    Livewire::test(Manage::class, ['addon' => 'cache'])
        ->call($action)
        ->assertDispatched(Index::CHANGED);

    $this->assertOperationLaunched(OperationKey::addon('cache'), ['dockyard:addon', '--', $command, 'cache']);
})->with([
    'start' => ['start', 'up'],
    'stop' => ['stop', 'down'],
    'restart' => ['restart', 'restart'],
]);

test('the panel of an add-on that keeps restarting says so and offers to stop it', function () {
    app(Dockyard::class)->createAddon(AddonType::MySql, 'db');
    $this->fakeDocker(['dockyard-addon-db' => ['mysql' => 'restarting']]);
    app(Docker::class)->forgetCache();

    Livewire::test(Manage::class, ['addon' => 'db'])
        ->assertSee(['Parcial', 'Se reinicia en bucle', 'Detener'])
        ->assertDontSee('Inicia el complemento para conectar');
});

test('removing an add-on keeps its data unless the panel asks to purge it', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    Livewire::test(Manage::class, ['addon' => 'cache'])->call('remove');

    $this->assertOperationLaunched(OperationKey::addon('cache'), ['dockyard:addon', '--', 'remove', 'cache']);
});

test('only the database add-ons have a databases section', function (AddonType $type, string $panel) {
    app(Dockyard::class)->createAddon($type, 'tools');

    Livewire::withQueryParams(['panel' => 'databases'])
        ->test(Manage::class, ['addon' => 'tools'])
        ->assertSet('panel', $panel)
        ->set('panel', 'databases')
        ->assertSet('panel', $panel)
        ->assertSeeHtml("wire:name=\"addons.manage.{$panel}\"");
})->with([
    'mysql' => [AddonType::MySql, 'databases'],
    'mariadb' => [AddonType::MariaDb, 'databases'],
    'postgres' => [AddonType::Postgres, 'databases'],
    'redis' => [AddonType::Redis, 'connection'],
    'mailpit' => [AddonType::Mailpit, 'connection'],
]);
