<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;

beforeEach(function () {
    $this->fakeDocker();
});

test('update changes the shown name and the port of a project, keeping its domain', function () {
    $this->linked('shop');

    $this->artisan('dockyard:update', ['slug' => 'shop', '--name' => 'Tienda', '--port' => '8080'])->assertSuccessful();

    $project = app(Dockyard::class)->project('shop');
    expect($project->name)->toBe('Tienda')
        ->and($project->webService->port)->toBe(8080);
});

test('update prints the address the site answers on, with the router port and without a certificate yet', function () {
    $this->linked('shop', https: true);
    app(Dockyard::class)->updateSettings(['http_port' => 8080]);

    $this->artisan('dockyard:update', ['slug' => 'shop', '--name' => 'Tienda'])
        ->expectsOutputToContain('Updated Tienda → http://shop.localhost:8080')
        ->assertSuccessful();
});

test('update refuses a call with nothing to change', function () {
    $this->linked('shop');

    $this->artisan('dockyard:update', ['slug' => 'shop'])
        ->expectsOutputToContain('Nothing to change')
        ->assertFailed();
});

test('update refuses a service the compose file does not have', function () {
    $this->linked('shop');

    $this->artisan('dockyard:update', ['slug' => 'shop', '--service' => 'nope'])
        ->expectsOutputToContain('The compose file has no service named [nope].')
        ->assertFailed();
});

test('update checks its options before waiting on a project the app is working on', function (array $options, string $refusal) {
    $this->linked('shop');
    $this->startOperation(OperationKey::project('shop'), OperationLabel::UpdatingRegistration);

    $this->artisan('dockyard:update', ['slug' => 'shop', ...$options])
        ->expectsOutputToContain($refusal)
        ->assertFailed();
})->with([
    'a port that is not a number' => [['--port' => 'http'], 'The port must be between 1 and 65535.'],
    'nothing to change' => [[], 'Nothing to change'],
]);
