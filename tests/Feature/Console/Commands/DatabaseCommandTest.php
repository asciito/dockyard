<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\OperationRequest;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Paths;
use App\Models\AddonDatabase;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->fakeDocker();
    $this->mysql = app(Dockyard::class)->createAddon(AddonType::MySql, 'db', credentials: ['password' => 'user-secret', 'root_password' => 'root-secret']);
});

test('db list shows the databases of every database add on, without passwords', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'pg');
    AddonDatabase::factory()->for($this->mysql)->withUser('shop', 'shop-secret')->create(['name' => 'shop']);

    Artisan::call('dockyard:db', ['--json' => true]);

    expect(json_decode(Artisan::output(), true))->toBe([
        ['addon' => 'db', 'database' => 'dockyard', 'username' => 'dockyard', 'initial' => true],
        ['addon' => 'db', 'database' => 'shop', 'username' => 'shop', 'initial' => false],
        ['addon' => 'pg', 'database' => 'dockyard', 'username' => 'dockyard', 'initial' => true],
    ]);
});

test('db list of an add on shows only its own', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'pg');

    $this->artisan('dockyard:db', ['action' => 'ls', 'addon' => 'pg'])
        ->expectsTable(['Add-on', 'Database', 'User', ''], [['pg', 'dockyard', 'dockyard', 'created with the add-on']])
        ->assertSuccessful();
});

test('db create creates the database and says where its credentials are, never the password', function () {
    $this->fakeDatabaseServer($this->mysql);

    $exitCode = Artisan::call('dockyard:db', ['action' => 'create', 'addon' => 'db', 'database' => 'shop', '--user' => 'shop']);

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('Created shop in db for the user shop.', 'dockyard addon show db')
        ->not->toContain(AddonDatabase::query()->sole()->password);
});

test('db create asks for the password when told to', function () {
    $this->fakeDatabaseServer($this->mysql);

    $this->artisan('dockyard:db', ['action' => 'create', 'addon' => 'db', 'database' => 'shop', '--user' => 'shop', '--password' => true])
        ->expectsQuestion('Password for the new user', 'typed-secret')
        ->doesntExpectOutputToContain('typed-secret')
        ->assertSuccessful();

    expect(AddonDatabase::query()->sole()->password)->toBe('typed-secret');
});

test('db create cannot ask for a password without a terminal', function () {
    $this->fakeDatabaseServer($this->mysql);

    $this->artisan('dockyard:db', ['action' => 'create', 'addon' => 'db', 'database' => 'shop', '--user' => 'shop', '--password' => true, '--no-interaction' => true])
        ->expectsOutputToContain('Leave it out to get a random one.')
        ->assertFailed();

    expect($this->databaseStatements)->toBe([]);
});

test('db create and remove need both names', function (string $action) {
    $this->artisan('dockyard:db', ['action' => $action, 'addon' => 'db'])
        ->expectsOutputToContain("Name the add-on and the database: `dockyard db {$action} <add-on> <database>`.")
        ->assertFailed();
})->with(['create', 'remove']);

test('db remove says what goes and asks first', function (string $answer, bool $removed) {
    AddonDatabase::factory()->for($this->mysql)->withUser('shop')->create(['name' => 'shop']);
    $this->fakeDatabaseServer($this->mysql);

    $this->artisan('dockyard:db', ['action' => 'remove', 'addon' => 'db', 'database' => 'shop'])
        ->expectsOutputToContain('Removing shop from db deletes all its data, and its user shop.')
        ->expectsConfirmation('Delete the database shop?', $answer)
        ->assertSuccessful();

    expect(AddonDatabase::query()->count())->toBe($removed ? 0 : 1)
        ->and($this->databaseStatements === [])->toBe(! $removed);
})->with(['confirmed' => ['yes', true], 'declined' => ['no', false]]);

test('db remove needs force without a terminal', function () {
    AddonDatabase::factory()->for($this->mysql)->create(['name' => 'shop']);
    $this->fakeDatabaseServer($this->mysql);
    $arguments = ['action' => 'rm', 'addon' => 'db', 'database' => 'shop', '--no-interaction' => true];

    $this->artisan('dockyard:db', $arguments)->expectsOutputToContain('Run it again with --force to go ahead.')->assertFailed();
    expect($this->databaseStatements)->toBe([]);

    $this->artisan('dockyard:db', [...$arguments, '--force' => true])->assertSuccessful();
    expect(AddonDatabase::query()->count())->toBe(0);
});

test('db changes nothing while something else works on the add on', function (string $action) {
    AddonDatabase::factory()->for($this->mysql)->create(['name' => 'shop']);
    $this->fakeDatabaseServer($this->mysql);
    $this->startOperation(OperationKey::addon('db'));

    $this->artisan('dockyard:db', ['action' => $action, 'addon' => 'db', 'database' => $action === 'create' ? 'blog' : 'shop', ...($action === 'remove' ? ['--force' => true] : [])])
        ->expectsOutputToContain('Dockyard is already working on db.')
        ->assertFailed();

    expect($this->databaseStatements)->toBe([]);
})->with(['create', 'remove']);

test('the operations the app launches create and remove a database, with no password in their log', function () {
    $this->fakeDatabaseServer($this->mysql);
    $key = OperationKey::addon('db');
    $run = function (OperationLabel $label) use ($key): string {
        $command = OperationRequest::databaseCommand('db', 'shop', $label, $label === OperationLabel::CreatingDatabase ? 'shop' : null);

        array_splice($command, 1, 0, ["--operation={$key}"]);

        expect(Artisan::call(implode(' ', $command)))->toBe(0);

        return Artisan::output();
    };

    $output = $run(OperationLabel::CreatingDatabase);
    expect($output)->not->toContain(AddonDatabase::query()->sole()->password)
        ->and(app(Operations::class)->state($key)->successful)->toBeTrue()
        ->and((string) @file_get_contents(app(Paths::class)->operation('addon.db')))->not->toContain('secret');

    $run(OperationLabel::RemovingDatabase);
    expect(AddonDatabase::query()->count())->toBe(0);
});
