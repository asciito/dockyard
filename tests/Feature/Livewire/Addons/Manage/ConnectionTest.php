<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Livewire\Addons\Manage\Connection;
use App\Models\AddonDatabase;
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

test('the section leaves out the root password, which is not for connecting an app', function () {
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

test('the section connects to one database of the add-on as its user', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');
    AddonDatabase::factory()->for($addon)->withUser('blog_app', 'blog-secret')->create(['name' => 'blog']);

    Livewire::test(Connection::class, ['addon' => 'main-db', 'database' => 'blog'])
        ->assertSee('postgresql://blog_app:blog-secret@main-db:5432/blog')
        ->set('context', 'mac')
        ->assertSee('postgresql://blog_app:blog-secret@127.0.0.1:')
        ->assertDontSee($addon->credentials['password']);
});

test('a database that is gone shows no credentials instead of the ones of the add-on', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');
    $database = AddonDatabase::factory()->for($addon)->create(['name' => 'blog']);
    $component = Livewire::test(Connection::class, ['addon' => 'main-db', 'database' => 'blog']);
    $database->delete();

    $component->call('refreshState')->assertOk()->assertDontSee($addon->credentials['password']);
});
