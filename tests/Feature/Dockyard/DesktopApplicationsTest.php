<?php

use App\Dockyard\Addons\Addons;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Host\Editor;
use App\Dockyard\Host\Terminal;
use App\Models\AddonDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

test('without a choice, the first installed application of each list is used', function () {
    $this->installApplications('Zed', 'Cursor', 'Ghostty', 'Terminal', 'Postico 2', 'Sequel Ace');

    $dockyard = app(Dockyard::class);

    expect($dockyard->editor())->toBe(Editor::Cursor)
        ->and($dockyard->terminalApp())->toBe(Terminal::Ghostty)
        ->and($dockyard->databaseClient())->toBe(DatabaseClient::SequelAce);
});

test('without a choice and nothing installed, each list has its default', function () {
    $dockyard = app(Dockyard::class);

    expect($dockyard->editor())->toBe(Editor::VisualStudioCode)
        ->and($dockyard->terminalApp())->toBe(Terminal::Terminal)
        ->and($dockyard->databaseClient())->toBe(DatabaseClient::TablePlus);
});

test('the choice wins over what is installed', function () {
    $this->installApplications('Cursor', 'iTerm', 'TablePlus');
    $dockyard = app(Dockyard::class);

    $dockyard->updateSettings(['editor' => 'zed', 'terminal' => 'warp', 'database_client' => 'postico']);

    expect($dockyard->editor())->toBe(Editor::Zed)
        ->and($dockyard->terminalApp())->toBe(Terminal::Warp)
        ->and($dockyard->databaseClient())->toBe(DatabaseClient::Postico);
});

test('an add-on opens in the chosen client', function () {
    $this->fakeDocker(results: ["'open' *" => Process::result()]);
    $dockyard = app(Dockyard::class);
    $dockyard->updateSettings(['database_client' => 'sequel-ace']);
    $addon = $dockyard->createAddon(AddonType::MySql, 'db');

    expect($dockyard->openInDatabaseClient($addon))->toBeTrue();

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', '-a', 'Sequel Ace', app(Addons::class)->clientUrl($addon, DatabaseClient::SequelAce)]);
});

test('a database add-on opens as its administrator and in a database created in it', function () {
    $this->fakeDocker(results: ["'open' *" => Process::result()]);
    $dockyard = app(Dockyard::class);
    $dockyard->updateSettings(['database_client' => 'sequel-ace']);
    $addon = $dockyard->createAddon(AddonType::MySql, 'db', ports: ['main' => 13306], credentials: ['root_password' => 'root-secret']);
    $database = AddonDatabase::factory()->for($addon)->withUser('shop', 'shop-secret')->create(['name' => 'shop']);

    $dockyard->openInDatabaseClient($addon, $dockyard->addonAdministrator($addon));
    $dockyard->openInDatabaseClient($addon, $database->login());

    Process::assertRan(fn (PendingProcess $p) => str_contains((string) last((array) $p->command), '://root:root-secret@127.0.0.1:13306/dockyard'));
    Process::assertRan(fn (PendingProcess $p) => str_contains((string) last((array) $p->command), '://shop:shop-secret@127.0.0.1:13306/shop'));
});

test('an add-on the chosen client does not open is refused', function () {
    $this->fakeDocker();
    $dockyard = app(Dockyard::class);
    $dockyard->updateSettings(['database_client' => 'postico']);

    expect(fn () => $dockyard->openInDatabaseClient($dockyard->createAddon(AddonType::Redis, 'cache')))
        ->toThrow('Postico 2 does not open Redis add-ons.');
});
