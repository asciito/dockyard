<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Livewire\Addons\Manage\Connection;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker();
});

test('the section shows the address for the mac', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');

    Livewire::test(Connection::class, ['addon' => 'main-db'])
        ->assertSee('main-db:5432')
        ->set('context', 'mac')
        ->assertSeeText('DB_HOST=127.0.0.1');
});

test('the section leaves out the root password, kept in the settings', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::MySql, 'Main DB');

    Livewire::test(Connection::class, ['addon' => 'main-db'])
        ->assertSee('Copiar Contraseña')
        ->assertSee('Copiar URL de conexión')
        ->assertDontSee('Contraseña de root');

    expect($addon->credentials)->toHaveKey('root_password');
});

test('the section shows no connection url for add-ons without credentials in it', function (AddonType $type) {
    app(Dockyard::class)->createAddon($type, 'Tools');

    Livewire::test(Connection::class, ['addon' => 'tools'])
        ->assertSee('Host')
        ->assertDontSee('URL de conexión');
})->with([AddonType::RustFs, AddonType::Mailpit]);

test('the add on of a section cannot be changed from the browser', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    Livewire::test(Connection::class, ['addon' => 'main-db'])->set('addon', 'cache');
})->throws(CannotUpdateLockedPropertyException::class);
