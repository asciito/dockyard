<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Livewire\Addons\Create;
use App\Livewire\Addons\Index;
use App\View\Toast;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('adding an add-on runs in the background under its name', function () {
    Livewire::test(Create::class)
        ->call('open', 'postgres')
        ->assertSet('creating', true)
        ->assertSet('newVersion', config('dockyard.addon_versions.postgres')[0])
        ->assertSet('newPort', 5432)
        ->set('newName', 'Main DB')
        ->call('create')
        ->assertHasNoErrors()
        ->assertSet('creating', false)
        ->assertDispatched(Toast::EVENT, fn (string $event, array $toast) => $toast['text'] === 'Agregando main-db…')
        ->assertDispatched(Index::CHANGED);

    $version = config('dockyard.addon_versions.postgres')[0];
    $this->assertOperationLaunched(OperationKey::addon('main-db'), ['dockyard:addon', '--name=main-db', "--tag={$version}", '--port=5432', '--start', '--', 'create', 'postgres']);
    expect(app(Dockyard::class)->addon('main-db'))->toBeNull();
});

test('a taken add-on name stays in the dialog with the reason on the field', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'db');

    Livewire::test(Create::class)
        ->call('open', 'postgres')
        ->set('newName', 'db')
        ->call('create')
        ->assertHasErrors(['newName'])
        ->assertSet('creating', true);

    $this->assertOperationNotLaunched();
});

test('a taken port stays in the dialog with the reason on the port field', function () {
    $this->host->shouldReceive('portInUse')->with(5433)->andReturn(true);

    Livewire::test(Create::class)
        ->call('open', 'postgres')
        ->set('newPort', 5433)
        ->call('create')
        ->assertHasErrors(['newPort' => 'Algo de este Mac ya escucha en el puerto 5433. Elige otro.'])
        ->assertHasNoErrors(['newName'])
        ->assertSet('creating', true);

    $this->assertOperationNotLaunched();
});

test('the dialog names the host the add-on will have', function () {
    Livewire::test(Create::class)
        ->call('open', 'redis')
        ->assertSee('Es el host en la red: redis:6379.')
        ->set('newName', 'cache')
        ->assertSee('Es el host en la red: cache:6379.');
});

test('the port names its role only when the add-on has more than one', function () {
    Livewire::test(Create::class)
        ->call('open', 'redis')
        ->assertSee('Puerto en tu Mac')
        ->assertDontSee('Puerto en tu Mac (Puerto)')
        ->call('open', 'mailpit')
        ->assertSee('Puerto en tu Mac (SMTP)');
});

test('a wrong field is named in the language of the interface', function (string $locale, string $message) {
    app()->setLocale($locale);

    Livewire::test(Create::class)
        ->call('open', 'redis')
        ->set('newPort', 99999)
        ->call('create')
        ->assertHasErrors(['newPort' => $message]);
})->with([
    'en' => ['en', 'The port field must not be greater than 65535.'],
    'es' => ['es', 'El campo puerto no puede ser mayor que 65535.'],
]);
