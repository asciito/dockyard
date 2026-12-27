<?php

use App\Dockyard\Addons\Addons;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Addons\DatabaseLogin;
use App\Dockyard\Dockyard;
use App\Dockyard\Host\DatabaseClient;
use App\Livewire\Addons\OpenInClient;
use App\Models\Addon;
use App\Models\AddonDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Native\Desktop\Facades\Alert;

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

/**
 * A MySQL add-on named `db`, with a database `administrator` whose user is
 * `shop_app`: a database can have any of the words the event uses.
 */
function addonWithDatabase(): Addon
{
    $addon = app(Dockyard::class)->createAddon(AddonType::MySql, 'db', credentials: ['root_password' => 'root-secret']);
    AddonDatabase::factory()->for($addon)->withUser('shop_app', 'shop-secret')->create(['name' => 'administrator']);

    return $addon;
}

test('the client opens with the credentials asked for, after confirming', function (array $asked, string $user, string $password, string $database) {
    $addon = addonWithDatabase();

    $component = Livewire::test(OpenInClient::class)
        ->dispatch(OpenInClient::OPEN, ...['key' => 'db', ...$asked])
        ->assertSet('confirming', true)
        ->assertSee("¿Abrir db en TablePlus como {$user}?")
        ->assertSee("a la base de datos {$database} de MySQL")
        ->assertDontSee($password);

    expect(json_encode($component->snapshot))->not->toContain($password);

    $component->call('open');

    $url = app(Addons::class)->clientUrl($addon, DatabaseClient::TablePlus, new DatabaseLogin($database, $user, $password));
    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', '-a', 'TablePlus', $url]);
})->with([
    'the administrator' => [['administrator' => true], 'root', 'root-secret', 'dockyard'],
    'a database' => [['database' => 'administrator'], 'shop_app', 'shop-secret', 'administrator'],
]);

test('what the add-on does not have never opens with its own credentials', function (AddonType $type, array $asked) {
    app(Dockyard::class)->createAddon($type, 'tools');

    Livewire::test(OpenInClient::class)
        ->call('ask', 'tools', ...$asked)
        ->assertSet('confirming', false)
        ->call('open');

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('TablePlus', (array) $p->command, true));
})->with([
    'an unknown database' => [AddonType::MySql, ['mysql']],
    'an empty name' => [AddonType::MySql, ['']],
    'a url' => [AddonType::MySql, ['x@evil.test/']],
    'a database of redis' => [AddonType::Redis, ['dockyard']],
    'the administrator of redis' => [AddonType::Redis, [null, true]],
]);

test('a database removed before confirming does not open', function () {
    $addon = addonWithDatabase();
    $component = Livewire::test(OpenInClient::class)->call('ask', 'db', 'administrator')->assertSet('confirming', true);
    $addon->databases()->delete();

    $component->call('open')->assertSet('confirming', false);

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('TablePlus', (array) $p->command, true));
});

test('inside the app the native dialog names the user and opens with its credentials', function () {
    $this->insideNativeApp();
    $addon = addonWithDatabase();
    $alert = Mockery::mock();
    $alert->shouldReceive('new', 'type', 'title', 'detail', 'buttons', 'defaultId', 'cancelId')->andReturnSelf();
    $alert->shouldReceive('show')->once()->with('¿Abrir db en TablePlus como root?')->andReturn(0);
    Alert::swap($alert);

    Livewire::test(OpenInClient::class)->dispatch(OpenInClient::OPEN, key: 'db', administrator: true);

    $url = app(Addons::class)->clientUrl($addon, DatabaseClient::TablePlus, app(Dockyard::class)->addonAdministrator($addon));
    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', '-a', 'TablePlus', $url]);
});
