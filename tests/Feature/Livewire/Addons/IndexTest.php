<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use App\Livewire\Addons\Create;
use App\Livewire\Addons\Index;
use App\Livewire\Addons\Manage;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Js;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('an add-on being added shows as a provisional card, and its failure until it is discarded', function () {
    $this->startOperation(OperationKey::addon('cache'), OperationLabel::Adding);

    $component = Livewire::test(Index::class)->assertSee('Agregando…')->assertDontSee('Ver registro');

    app(Operations::class)->finish(OperationKey::addon('cache'), false, new Message('Port 6379 is already in use.'));

    $component->call('$refresh')
        ->assertSee('No se pudo agregar cache: Port 6379 is already in use.')
        ->call('discard', 'cache')
        ->assertDontSee('No se pudo agregar cache');
});

test('the card and the panel of an add-on that keeps restarting say so and offer to stop it', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'db');
    $this->fakeDocker(['dockyard-addon-db' => ['postgres' => 'restarting']], $this->operationLaunches());
    app(Docker::class)->forgetCache();

    Livewire::test(Index::class)
        ->assertSee('Se reinicia en bucle')
        ->assertSee('Detener db')
        ->assertDontSee('Iniciar db');

    Livewire::test(Manage::class, ['addon' => 'db'])
        ->assertSee('Se reinicia en bucle')
        ->assertSeeHtml('wire:click="stop"')
        ->assertDontSeeHtml('wire:click="start"');
});

test('each type of the catalog opens the dialog with it chosen', function (AddonType $type) {
    $open = Js::from(Create::OPEN);
    $chosen = Js::from($type->value);

    Livewire::test(Index::class)
        ->assertSeeHtml("\$dispatchTo('addons.create', {$open}, { type: {$chosen} })");

    Livewire::test(Create::class)
        ->dispatch(Create::OPEN, type: $type->value)
        ->assertSet('creating', true)
        ->assertSet('newType', $type->value);
})->with(AddonType::cases());

test('an add on can be opened from a link', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB');

    $this->get('/addons?addon=main-db')->assertOk()->assertSee('main-db')->assertSeeHtml('wire:name="addons.manage"');
});

test('the panel opens only for an add-on that exists', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    Livewire::test(Index::class)
        ->call('manage', 'nope')
        ->assertSet('selected', null)
        ->assertDontSeeHtml('wire:name="addons.manage"')
        ->call('manage', 'cache')
        ->assertSet('selected', 'cache')
        ->assertSeeHtml('wire:name="addons.manage"');
});

test('the panel goes away once it closes', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    Livewire::withQueryParams(['addon' => 'cache'])
        ->test(Index::class)
        ->assertSeeHtml('wire:name="addons.manage"')
        ->dispatch(Manage::CLOSED)
        ->assertSet('selected', null)
        ->assertDontSeeHtml('wire:name="addons.manage"');
});

test('an add-on is started from its card', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    Livewire::test(Index::class)->call('start', 'cache');

    $this->assertOperationLaunched(OperationKey::addon('cache'), ['dockyard:addon', '--', 'up', 'cache']);
});

test('an add on console opens from its id', function () {
    $this->fakeDocker(results: ["'open' *" => Process::result()]);
    app(Dockyard::class)->createAddon(AddonType::Mailpit, 'mail');

    Livewire::test(Index::class)->call('openAddonConsole', 'mail');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', 'http://mail.localhost']);
});

test('the lifecycle buttons of an add-on card launch their command as an operation', function (string $action, string $command) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    Livewire::test(Index::class)->call($action, 'cache');

    $this->assertOperationLaunched(OperationKey::addon('cache'), ['dockyard:addon', '--', $command, 'cache']);
})->with([
    'start' => ['start', 'up'],
    'stop' => ['stop', 'down'],
    'restart' => ['restart', 'restart'],
]);

test('the lifecycle buttons of an add-on that does not exist launch nothing', function (string $action) {
    Livewire::test(Index::class)->call($action, 'ghost');

    $this->assertOperationNotLaunched();
})->with(['start', 'stop', 'restart']);
