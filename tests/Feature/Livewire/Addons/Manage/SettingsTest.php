<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Livewire\Addons\Index;
use App\Livewire\Addons\Manage\Settings;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('saving the settings of an add on changes its port', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');

    Livewire::test(Settings::class, ['addon' => 'main-db'])
        ->set('editPorts.main', 6543)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched(Index::CHANGED);

    expect(app(Dockyard::class)->addon('main-db')->mainPort())->toBe(6543);
});

test('the version of a database warns about what changing it does to its data', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');

    Livewire::test(Settings::class, ['addon' => 'main-db'])
        ->assertSee('PostgreSQL no abre datos de otra versión mayor')
        ->assertSee('La base de datos crea el usuario y la contraseña solo al iniciar con datos vacíos');
});

test('the root password is kept in the settings', function () {
    app(Dockyard::class)->createAddon(AddonType::MySql, 'Main DB');

    Livewire::test(Settings::class, ['addon' => 'main-db'])->assertSee('Contraseña de root');
});

test('resetting the data of an add on is confirmed first', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');

    Livewire::test(Settings::class, ['addon' => 'main-db'])
        ->assertSee('¿Reiniciar los datos de main-db?')
        ->assertSee('Se borra el volumen dockyard-addon-main-db-data')
        ->set('confirmingReset', true)
        ->call('resetData')
        ->assertSet('confirmingReset', false)
        ->assertDispatched(Index::CHANGED);

    $this->assertOperationLaunched(OperationKey::addon('main-db'), ['dockyard:addon', '--', 'reset', 'main-db']);
});

test('the section keeps quiet once its add-on is gone', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $component = Livewire::test(Settings::class, ['addon' => 'cache']);
    app(Dockyard::class)->removeAddon('cache');

    $component->call('refreshState')->assertOk();
});

test('the switch marks the add on to start when dockyard opens, without an operation', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    $component = Livewire::test(Settings::class, ['addon' => 'cache'])->call('toggleStartOnLaunch');

    expect(app(Dockyard::class)->addon('cache')->start_on_launch)->toBeTrue();
    $this->assertOperationNotLaunched();

    $component->call('toggleStartOnLaunch');

    expect(app(Dockyard::class)->addon('cache')->start_on_launch)->toBeFalse();
});
