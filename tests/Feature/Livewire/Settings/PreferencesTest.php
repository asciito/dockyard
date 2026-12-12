<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Host\Editor;
use App\Dockyard\Host\Terminal;
use App\Dockyard\Operations\OperationKey;
use App\Events\StateChanged;
use App\Livewire\Settings\Preferences;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('the preferences persist the teardown on quit', function () {
    Livewire::test(Preferences::class)
        ->set('teardownOnQuit', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotDispatched(Preferences::OPERATION_STARTED);

    expect(app(Dockyard::class)->teardownOnQuit())->toBeFalse();
});

test('a setting changed elsewhere fills the form again', function () {
    $component = Livewire::test(Preferences::class)->assertSet('editor', 'code');

    app(Dockyard::class)->updateSettings(['editor' => 'zed']);

    $component->dispatch('native:'.StateChanged::class)->assertSet('editor', 'zed');
});

test('a setting changed elsewhere leaves the form alone while the user edits it', function () {
    $component = Livewire::test(Preferences::class)->set('thumbnailInterval', 30);

    app(Dockyard::class)->updateSettings(['editor' => 'zed']);

    $component->dispatch('native:'.StateChanged::class)
        ->assertSet('editor', 'code')
        ->assertSet('thumbnailInterval', 30);
});

test('the editor is chosen from a list', function () {
    Livewire::test(Preferences::class)
        ->assertSeeHtml('<option value="cursor">Cursor</option>')
        ->set('editor', 'cursor')
        ->call('save')
        ->assertHasNoErrors()
        ->set('editor', '/tmp/x.command')
        ->call('save')
        ->assertHasErrors(['editor']);

    expect(app(Dockyard::class)->editor())->toBe(Editor::Cursor);
});

test('the terminal and the database client start from the installed ones and are saved', function () {
    $this->installApplications('Ghostty', 'Postico 2');

    Livewire::test(Preferences::class)
        ->assertSet('terminal', 'ghostty')
        ->assertSet('databaseClient', 'postico')
        ->assertSeeHtml('<option value="iterm">iTerm2</option>')
        ->set('terminal', 'warp')
        ->set('databaseClient', 'sequel-ace')
        ->call('save')
        ->assertHasNoErrors();

    expect(app(Dockyard::class)->terminalApp())->toBe(Terminal::Warp)
        ->and(app(Dockyard::class)->databaseClient())->toBe(DatabaseClient::SequelAce);
});

test('exposing the sites to the network recreates a running router', function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: $this->operationLaunches());

    Livewire::test(Preferences::class)
        ->set('exposeToNetwork', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched(Preferences::OPERATION_STARTED);

    expect(app(Dockyard::class)->settings()['expose_to_network'])->toBeTrue();
    $this->assertOperationLaunched(OperationKey::router(), ['dockyard:router', 'up']);
});

test('changing the published ports with the router stopped rewrites the sites in the background', function () {
    Livewire::test(Preferences::class)
        ->set('httpPort', 8080)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched(Preferences::OPERATION_STARTED);

    $this->assertOperationLaunched(OperationKey::router(), ['dockyard:router', 'sync']);
});

test('opening at login is off and disabled while developing, and says why', function () {
    Livewire::test(Preferences::class)
        ->assertSet('openAtLogin', false)
        ->assertSee('Solo funciona con la app instalada, no al desarrollarla.');
});

test('saving opens dockyard at login in the packaged app, and the box says what macos keeps', function () {
    $agents = $this->simulatePackagedApp();

    Livewire::test(Preferences::class)
        ->assertDontSee('Solo funciona con la app instalada')
        ->set('openAtLogin', true)
        ->call('save')
        ->assertSet('openAtLogin', true);

    expect("{$agents}/mx.aydev.dockyard.login.plist")->toBeFile();

    Livewire::test(Preferences::class)
        ->assertSet('openAtLogin', true)
        ->set('openAtLogin', false)
        ->call('save')
        ->assertSet('openAtLogin', false);

    expect("{$agents}/mx.aydev.dockyard.login.plist")->not->toBeFile();
});
