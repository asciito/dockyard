<?php

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;

/*
 * One registry database in the Dockyard home for every process, ready for
 * several of them at once, and migrated by whichever entry point runs first.
 * The other tests use it in memory.
 */

test('the registry database is a file in the dockyard home, readable by the user only', function () {
    $database = registryDatabaseInHome();

    $database->connection()->statement('create table probe (id integer)');

    expect($database->connection()->getDatabaseName())->toBe($this->home.'/dockyard.sqlite')
        ->and(fileperms($this->home.'/dockyard.sqlite') & 0777)->toBe(0600);
});

test('the registry database is ready for several processes at once', function () {
    $connection = registryDatabaseInHome()->connection();

    expect($connection->scalar('PRAGMA journal_mode'))->toBe('wal')
        ->and($connection->scalar('PRAGMA busy_timeout'))->toBe(5000)
        ->and($connection->scalar('PRAGMA foreign_keys'))->toBe(1);
});

test('a transaction takes the write lock as soon as it starts', function () {
    $database = registryDatabaseInHome();
    $other = $database->connect([...config('database.connections.dockyard'), 'busy_timeout' => 1], 'other-process');

    $database->connection()->beginTransaction();

    expect(fn () => $other->beginTransaction())->toThrow(PDOException::class, 'database is locked');
});

test('a new database is migrated', function () {
    $database = registryDatabaseInHome();

    $database->ensureMigrated();

    expect(Schema::connection('dockyard')->hasTable('notes'))->toBeTrue();
});

test('a database that is up to date is not migrated again', function () {
    $database = registryDatabaseInHome();
    $database->ensureMigrated();
    Event::fake([NoPendingMigrations::class]);

    $database->ensureMigrated();

    Event::assertNotDispatched(NoPendingMigrations::class);
});

test('a process waits for the one that is migrating, then finds the database up to date', function () {
    $database = registryDatabaseInHome();
    $other = anotherProcessDatabase();
    $lock = $other->migrationLock();
    $lock->get();
    Sleep::fake();
    $waited = false;
    Sleep::whenFakingSleep(function () use ($lock, $other, &$waited): void {
        // The other process finishes: it lets go of the lock and migrates.
        $waited = true;
        $lock->release();
        $other->ensureMigrated();
    });
    Event::fake([NoPendingMigrations::class]);

    $database->ensureMigrated();

    expect($waited)->toBeTrue()
        ->and(Schema::connection('dockyard')->hasTable('notes'))->toBeTrue();
    Event::assertNotDispatched(NoPendingMigrations::class);
});

test('a process gives up when another one keeps migrating for too long', function () {
    $database = registryDatabaseInHome();
    anotherProcessDatabase()->migrationLock()->get();
    Sleep::fake(syncWithCarbon: true);

    expect(fn () => $database->ensureMigrated())->toThrow(DockyardException::class, 'Another Dockyard process is still updating the database.')
        ->and(Schema::connection('dockyard')->hasTable('notes'))->toBeFalse();
});

test('a database migrated by a newer dockyard is refused', function () {
    $database = registryDatabaseInHome();
    $this->registryDatabaseFromNewerVersion();

    expect(fn () => $database->ensureMigrated())->toThrow(DockyardException::class, 'This copy of Dockyard is older than its database.');
});

/**
 * The registry database in the Dockyard home instead of the tests' in-memory
 * one, with the migration of tests/Fixtures/migrations.
 */
function registryDatabaseInHome(): DockyardDatabase
{
    config(['database.connections.dockyard.database' => null]);
    DB::purge(DockyardDatabase::CONNECTION);

    return fixtureDatabase(app('db'));
}

/**
 * The registry database as another process sees it: its own connections to
 * the same file.
 */
function anotherProcessDatabase(): DockyardDatabase
{
    $databases = new DatabaseManager(app(), app('db.factory'));
    $database = fixtureDatabase($databases);
    $databases->extend(DockyardDatabase::CONNECTION, fn (array $config, string $name) => $database->connect($config, $name));

    return $database;
}

function fixtureDatabase(DatabaseManager $databases): DockyardDatabase
{
    return new DockyardDatabase(
        paths: app(Paths::class),
        databases: $databases,
        factory: app('db.factory'),
        migrator: app('migrator'),
        files: app('files'),
        migrations: base_path('tests/Fixtures/migrations'),
    );
}
