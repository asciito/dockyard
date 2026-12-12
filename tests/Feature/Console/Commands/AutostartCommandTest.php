<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
});

test('autostart marks the project of the current folder to start when dockyard opens', function () {
    $path = $this->linked('shop')->path;
    $this->resetProcessFakes();

    $this->artisan('dockyard:autostart', ['--cwd' => $path])
        ->expectsOutputToContain('shop starts when Dockyard opens.')
        ->assertSuccessful();

    expect(app(Dockyard::class)->project('shop')->start_on_launch)->toBeTrue();
    Process::assertNothingRan();
});

test('autostart --off unmarks the project', function () {
    $this->linked('shop');
    app(Dockyard::class)->startOnLaunch('shop');

    $this->artisan('dockyard:autostart', ['slug' => 'shop', '--off' => true])
        ->expectsOutputToContain('shop no longer starts when Dockyard opens.')
        ->assertSuccessful();

    expect(app(Dockyard::class)->project('shop')->start_on_launch)->toBeFalse();
});

test('autostart marks an add on by its name', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    $this->artisan('dockyard:autostart', ['--addon' => 'cache'])->assertSuccessful();

    expect(app(Dockyard::class)->addon('cache')->start_on_launch)->toBeTrue();
});

test('autostart refuses an add on that does not exist', function () {
    $this->artisan('dockyard:autostart', ['--addon' => 'nope'])
        ->expectsOutputToContain('No add-on is named [nope].')
        ->assertFailed();
});
