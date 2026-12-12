<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\ServiceChoice;
use App\Livewire\Projects\Show\Services;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
    app(Dockyard::class)->link($this->projectFolder('shop', [
        'compose.yaml' => "services:\n  app:\n    image: php\n    expose: ['8080']\n  panel:\n    image: adminer\n    expose: ['9000']\n",
    ]), https: false);
});

test('the tab lists the services with where their settings come from and hides the host ports card when nothing clashes', function () {
    Livewire::test(Services::class, ['slug' => 'shop'])
        ->assertSeeText('shop.localhost')
        ->assertSeeText('panel')
        ->assertSeeText('Detectado')
        ->assertDontSeeText('Puertos del equipo');
});

test('saving the dialog configures the service in the background', function () {
    Livewire::test(Services::class, ['slug' => 'shop'])
        ->call('edit', 'panel')
        ->assertSet('configuring', true)
        ->assertSet('port', 9000)
        ->set('host', 'admin')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('configuring', false);

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:service', '--host=admin', '--port=9000', '--no-vite', '--', 'set', 'panel', 'shop']);
});

test('a subdomain that is not valid stays in the dialog with the reason', function () {
    Livewire::test(Services::class, ['slug' => 'shop'])
        ->call('edit', 'panel')
        ->set('host', 'not valid')
        ->call('save')
        ->assertHasErrors('host')
        ->assertSet('configuring', true);

    $this->assertOperationNotLaunched();
});

test('a service the user configured offers to go back to the compose file', function () {
    app(Dockyard::class)->configureService('shop', 'panel', new ServiceChoice(false, 'admin', null, false));

    Livewire::test(Services::class, ['slug' => 'shop'])
        ->assertSeeText('admin.shop.localhost')
        ->assertSeeText('Tuyo')
        ->call('edit', 'panel')
        ->assertSeeText('Volver a lo del compose')
        ->call('useCompose', 'panel');

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:service', '--', 'reset', 'panel', 'shop']);
});

test('a host port another project publishes can be moved from the tab', function () {
    $compose = "services:\n  db:\n    image: mysql\n    ports: ['3306:3306']\n";
    app(Dockyard::class)->link($this->projectFolder('blog', ['compose.yaml' => $compose]), https: false);
    app(Dockyard::class)->link($this->projectFolder('wiki', ['compose.yaml' => $compose]), https: false);

    Livewire::test(Services::class, ['slug' => 'wiki'])
        ->assertSeeText('Puertos del equipo')
        ->assertSeeText('blog (db) también lo publica.')
        ->call('publishPort', 'db', 3306, 3307)
        ->assertSeeText('3306 en db → 3307')
        ->assertDontSeeText('blog (db) también lo publica.')
        ->call('publishPort', 'db', 3306, 3306)
        ->assertSeeText('blog (db) también lo publica.');
});

test('the service being edited cannot be changed from the browser', function () {
    Livewire::test(Services::class, ['slug' => 'shop'])->set('editing', 'panel');
})->throws(CannotUpdateLockedPropertyException::class);
