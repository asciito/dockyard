<?php

use App\Dockyard\Addons\Addons;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Host\DatabaseClient;
use App\Livewire\Addons\OpenInClient;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: ["'open' *" => Process::result()]);
});

test('the database client opens only after confirming', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::Postgres, 'pg');

    $component = Livewire::test(OpenInClient::class)
        ->dispatch(OpenInClient::OPEN, key: 'pg')
        ->assertSet('confirming', true)
        ->assertSee('¿Abrir pg en TablePlus?')
        ->assertSee('TablePlus se conectará a PostgreSQL en 127.0.0.1:'.$addon->mainPort());

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('TablePlus', (array) $p->command, true));

    $component->call('open')->assertSet('confirming', false)->assertSet('missing', false);

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', '-a', 'TablePlus', app(Addons::class)->clientUrl($addon, DatabaseClient::TablePlus)]);
});

test('the dialogs name the client chosen in settings', function () {
    app(Dockyard::class)->updateSettings(['database_client' => 'postico']);
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'pg');

    Livewire::test(OpenInClient::class)
        ->call('ask', 'pg')
        ->assertSee('¿Abrir pg en Postico 2?');
});

test('add-ons that the client does not open are ignored', function () {
    app(Dockyard::class)->createAddon(AddonType::Mailpit, 'mail');
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    app(Dockyard::class)->updateSettings(['database_client' => 'sequel-ace']);

    Livewire::test(OpenInClient::class)->call('ask', 'mail')->assertSet('confirming', false);
    Livewire::test(OpenInClient::class)->call('ask', 'cache')->assertSet('confirming', false);
});

test('a missing client offers the download', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'pg', ports: ['main' => 5433]);
    $this->fakeDocker(results: ["*'TablePlus'*" => Process::result(errorOutput: 'Unable to find application named TablePlus', exitCode: 1)]);

    Livewire::test(OpenInClient::class)
        ->call('ask', 'pg')
        ->call('open')
        ->assertSet('confirming', false)
        ->assertSet('missing', true)
        ->assertSee('Descargar TablePlus');
});

test('the download opens the website of the chosen client', function () {
    app(Dockyard::class)->updateSettings(['database_client' => 'sequel-ace']);
    app(Dockyard::class)->createAddon(AddonType::MySql, 'db');

    Livewire::test(OpenInClient::class)->call('ask', 'db')->call('download');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', 'https://sequel-ace.com']);
});

test('the add on waiting to open cannot be chosen from the browser', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'pg');

    Livewire::test(OpenInClient::class)->set('pending', 'pg');
})->throws(CannotUpdateLockedPropertyException::class);
