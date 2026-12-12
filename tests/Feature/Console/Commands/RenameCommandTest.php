<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Support\Paths;

beforeEach(function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [...$this->certificateTools(), ...$this->operationLaunches()]);
});

test('rename gives the project in the current folder another name and domain', function () {
    $path = $this->linked('shop', https: false)->path;

    $this->artisan('dockyard:rename', ['name' => 'Tienda', '--cwd' => $path, '--operation' => 'project:shop'])
        ->expectsOutputToContain('Tienda → http://tienda.localhost')
        ->expectsOutputToContain('shop.localhost (no longer answers)')
        ->assertSuccessful();

    expect(app(Dockyard::class)->projects()->keys()->all())->toBe(['tienda'])
        ->and(app(Paths::class)->operation('project.shop'))->not->toBeFile();
});

test('rename prints the address the site answers on, with the router port and without a certificate yet', function () {
    $this->linked('shop', https: true);
    app(Dockyard::class)->updateSettings(['http_port' => 8080]);

    $this->artisan('dockyard:rename', ['name' => 'Tienda', 'slug' => 'shop'])
        ->expectsOutputToContain('Tienda → http://tienda.localhost:8080')
        ->assertSuccessful();
});

test('rename tells that the containers were stopped', function () {
    $this->fakeDocker(['shop' => ['web' => 'running']]);
    $this->linked('shop');

    $this->artisan('dockyard:rename', ['name' => 'Tienda', 'slug' => 'shop'])
        ->expectsOutputToContain('run `dockyard up` to start them at the new domain')
        ->assertSuccessful();
});

test('rename refuses a name another folder uses', function () {
    $this->linked('shop');
    $this->linked('blog');

    $this->artisan('dockyard:rename', ['name' => 'blog', 'slug' => 'shop'])
        ->expectsOutputToContain('[blog] is already used')
        ->assertFailed();

    expect(app(Dockyard::class)->projects()->keys()->all())->toBe(['blog', 'shop']);
});

test('rename from the terminal does not change a project the app is working on', function () {
    $this->linked('shop', https: false);
    $this->startOperation(OperationKey::project('shop'));

    $this->artisan('dockyard:rename', ['name' => 'Tienda', 'slug' => 'shop'])
        ->expectsOutputToContain('Dockyard is already working on shop. Try again when it finishes.')
        ->assertFailed();

    expect(app(Dockyard::class)->projects()->keys()->all())->toBe(['shop']);
});

test('rename does not take a domain the app is registering', function (array $options) {
    $this->linked('shop', https: false);
    $this->startOperation(OperationKey::project('tienda'), OperationLabel::Adding);

    $this->artisan('dockyard:rename', ['name' => 'Tienda', 'slug' => 'shop', ...$options])
        ->expectsOutputToContain('Dockyard is already working on Tienda. Try again when it finishes.')
        ->assertFailed();

    expect(app(Dockyard::class)->projects()->keys()->all())->toBe(['shop']);
})->with([
    'from the terminal' => [[]],
    'run by the app' => [['--operation' => 'project:shop']],
]);
