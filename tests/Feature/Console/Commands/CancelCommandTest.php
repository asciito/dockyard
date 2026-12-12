<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;

beforeEach(function () {
    $this->fakeDocker();
});

test('cancel ends the operation running on the project of the current folder', function () {
    $path = $this->linked('shop')->path;
    $key = OperationKey::project('shop');
    $this->cancellableOperation($key);

    $this->artisan('dockyard:cancel', ['--cwd' => $path])
        ->expectsOutputToContain('Cancelled "Starting" on shop.')
        ->assertSuccessful();

    expect(app(Operations::class)->state($key)->cancelled)->toBeTrue();
});

test('cancel ends the operation running on an add on', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $key = OperationKey::addon('cache');
    $this->cancellableOperation($key);

    $this->artisan('dockyard:cancel', ['--addon' => 'cache'])->assertSuccessful();

    expect(app(Operations::class)->state($key)->cancelled)->toBeTrue();
});

test('cancel says so when nothing is running', function () {
    $this->linked('shop');

    $this->artisan('dockyard:cancel', ['slug' => 'shop'])
        ->expectsOutputToContain('Nothing is running on shop.')
        ->assertFailed();
});

test('cancel refuses an add on that does not exist', function () {
    $this->artisan('dockyard:cancel', ['--addon' => 'nope'])
        ->expectsOutputToContain('No add-on is named [nope].')
        ->assertFailed();
});
