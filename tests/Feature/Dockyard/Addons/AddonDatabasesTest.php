<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Models\Addon;
use App\Models\AddonDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
});

/**
 * A database add-on named `db` with known passwords.
 */
function databaseAddon(AddonType $type): Addon
{
    $credentials = ['password' => 'user-secret', 'root_password' => 'root-secret'];

    return app(Dockyard::class)->createAddon($type, 'db', credentials: $credentials);
}

/**
 * The statements of $statements that change something.
 *
 * @param  list<string>  $statements
 * @return list<string>
 */
function changes(array $statements): array
{
    return array_values(array_filter($statements, fn (string $sql) => ! str_starts_with($sql, 'SELECT')));
}

test('creating a database gives the add on user every right on it alone', function (AddonType $type, array $expected) {
    $addon = databaseAddon($type);
    $this->fakeDatabaseServer($addon);

    $database = app(Dockyard::class)->createAddonDatabase('db', 'my_shop');

    expect(changes($this->databaseStatements))->toBe($expected)
        ->and($database->login()->username)->toBe('dockyard')
        ->and($database->login()->password)->toBe('user-secret')
        ->and($database->password)->toBeNull();
})->with([
    'mysql' => [AddonType::MySql, ['CREATE DATABASE `my_shop`;', "GRANT ALL PRIVILEGES ON `my\\_shop`.* TO 'dockyard'@'%';"]],
    'mariadb' => [AddonType::MariaDb, ['CREATE DATABASE `my_shop`;', "GRANT ALL PRIVILEGES ON `my\\_shop`.* TO 'dockyard'@'%';"]],
    'postgres' => [AddonType::Postgres, ['CREATE DATABASE "my_shop" OWNER "dockyard";', 'REVOKE ALL ON DATABASE "my_shop" FROM PUBLIC;']],
]);

test('creating a database for a new user creates the user first and keeps its password', function (AddonType $type, string $createUser) {
    $addon = databaseAddon($type);
    $this->fakeDatabaseServer($addon);

    $database = app(Dockyard::class)->createAddonDatabase('db', 'shop', 'shop.app', 'given-secret');

    expect(changes($this->databaseStatements)[0])->toBe($createUser)
        ->and($database->fresh()->password)->toBe('given-secret');
})->with([
    'mysql' => [AddonType::MySql, "CREATE USER 'shop.app'@'%' IDENTIFIED BY 'given-secret';"],
    'postgres, keeping it out of the log of the container' => [AddonType::Postgres, "SET log_statement = 'none'; SET log_min_error_statement = 'panic'; CREATE ROLE \"shop.app\" LOGIN PASSWORD 'given-secret';"],
]);

test('a new user gets a random password when none is given', function () {
    $this->fakeDatabaseServer(databaseAddon(AddonType::MySql));

    expect(app(Dockyard::class)->createAddonDatabase('db', 'shop', 'shop')->password)->toMatch('/^[A-Za-z0-9]{24}$/');
});

test('a user Dockyard created gets the rights on another database and keeps its password', function () {
    $addon = databaseAddon(AddonType::MySql);
    AddonDatabase::factory()->for($addon)->withUser('shop', 'shop-secret')->create(['name' => 'shop']);
    $this->fakeDatabaseServer($addon, existing: ['dockyard', 'shop']);

    $database = app(Dockyard::class)->createAddonDatabase('db', 'shop_test', 'shop');

    expect(changes($this->databaseStatements))->toBe(['CREATE DATABASE `shop_test`;', "GRANT ALL PRIVILEGES ON `shop\\_test`.* TO 'shop'@'%';"])
        ->and($database->password)->toBe('shop-secret');
});

test('a known user cannot be given another password', function (?string $user) {
    $addon = databaseAddon(AddonType::MySql);
    AddonDatabase::factory()->for($addon)->withUser('shop')->create();

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'blog', $user, 'another-secret'))
        ->toThrow(DockyardException::class, 'already has a password');
})->with(['the add-on user' => null, 'one Dockyard created' => 'shop']);

test('the passwords never reach the arguments nor the environment of a process', function (AddonType $type) {
    $this->fakeDatabaseServer(databaseAddon($type));

    app(Dockyard::class)->createAddonDatabase('db', 'shop', 'shop', 'given-secret');
    app(Dockyard::class)->removeAddonDatabase('db', 'shop');

    Process::assertRan(fn (PendingProcess $p) => str_contains((string) $p->input, 'given-secret'));
    Process::assertDidntRun(fn (PendingProcess $p) => str_contains(json_encode([$p->command, $p->environment]), '-secret'));
})->with([AddonType::MySql, AddonType::MariaDb, AddonType::Postgres]);

test('the administrator password is the first line of the input', function (AddonType $type, string $password, string $user) {
    $this->fakeDatabaseServer(databaseAddon($type));

    app(Dockyard::class)->createAddonDatabase('db', 'shop');

    Process::assertRan(fn (PendingProcess $p) => str_starts_with((string) $p->input, "{$password}\n") && last((array) $p->command) === $user);
})->with([
    'mysql' => [AddonType::MySql, 'root-secret', 'root'],
    'postgres' => [AddonType::Postgres, 'user-secret', 'dockyard'],
]);

test('nothing that exists is overwritten', function (string $database, ?string $user, array $existing, string $message) {
    $addon = databaseAddon(AddonType::MySql);
    AddonDatabase::factory()->for($addon)->create(['name' => 'registered']);
    $this->fakeDatabaseServer($addon, existing: ['dockyard', ...$existing]);

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', $database, $user))->toThrow(DockyardException::class, $message)
        ->and(changes($this->databaseStatements))->toBe([])
        ->and(AddonDatabase::query()->pluck('name')->all())->toBe(['registered']);
})->with([
    'a database Dockyard created' => ['registered', null, [], 'The database [registered] already exists in db.'],
    'the initial database' => ['dockyard', null, [], 'The database [dockyard] already exists in db.'],
    'a database created by other means' => ['legacy', null, ['legacy'], 'The database [legacy] already exists in db.'],
    'a user created by other means' => ['shop', 'admin', ['admin'], 'The user [admin] already exists in db and Dockyard did not create it.'],
]);

test('a stopped add on is refused before asking its server', function (string $method) {
    $addon = databaseAddon(AddonType::MySql);
    AddonDatabase::factory()->for($addon)->create(['name' => 'shop']);

    expect(fn () => app(Dockyard::class)->{$method}('db', $method === 'removeAddonDatabase' ? 'shop' : 'blog'))
        ->toThrow(DockyardException::class, 'db is not running. Start it and try again.');
    $this->assertComposeDidntRun('dockyard-addon-db', 'exec');
})->with(['createAddonDatabase', 'removeAddonDatabase']);

test('an add on that is not a database has none', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    expect(app(Dockyard::class)->addonDatabases($addon))->toBeEmpty()
        ->and(app(Dockyard::class)->addonAdministrator($addon))->toBeNull()
        ->and(fn () => app(Dockyard::class)->createAddonDatabase('cache', 'shop'))->toThrow(DockyardException::class, 'cache is not a database');
});

test('a failed step undoes only what this call created', function (string $failing, array $undone) {
    $addon = databaseAddon(AddonType::MySql);
    $this->fakeDatabaseServer($addon, answer: fn (string $sql) => str_starts_with($sql, $failing) ? Process::result(errorOutput: 'ERROR 1007 (HY000) at line 1: nope', exitCode: 1) : null);

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'shop', 'shop', 'given-secret'))
        ->toThrow(DockyardException::class, 'ERROR 1007 (HY000) at line 1: nope')
        ->and(array_values(array_filter($this->databaseStatements, fn (string $sql) => str_starts_with($sql, 'DROP'))))->toBe($undone)
        ->and(AddonDatabase::query()->count())->toBe(0);
})->with([
    'the user' => ['CREATE USER', []],
    'the database' => ['CREATE DATABASE', ["DROP USER IF EXISTS 'shop'@'%';"]],
    'the rights' => ['GRANT', ['DROP DATABASE IF EXISTS `shop`;', "DROP USER IF EXISTS 'shop'@'%';"]],
]);

test('what cannot be registered is undone, without the password in the error', function () {
    $this->fakeDatabaseServer(databaseAddon(AddonType::MySql));
    AddonDatabase::creating(function (AddonDatabase $database): void {
        // Another process registered the same name since it was checked.
        AddonDatabase::query()->insert(['addon_id' => $database->addon_id, 'name' => $database->name, 'username' => 'dockyard']);
    });

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'shop', 'shop', 'given-secret'))
        ->toThrow(function (DockyardException $e) {
            expect($e->getMessage())->toContain('Dockyard could not register the database [shop]')->not->toContain('given-secret');
        });
    expect($this->databaseStatements)->toContain('DROP DATABASE IF EXISTS `shop`;', "DROP USER IF EXISTS 'shop'@'%';");
});

test('what cannot be undone is named', function () {
    $refused = Process::result(errorOutput: 'ERROR 1 (HY000): nope', exitCode: 1);
    $this->fakeDatabaseServer(databaseAddon(AddonType::MySql), answer: fn (string $sql) => str_starts_with($sql, 'GRANT') || str_starts_with($sql, 'DROP USER') ? $refused : null);

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'shop', 'shop'))
        ->toThrow(DockyardException::class, "This remains in db:\n- the user [shop]\nThe rights on [shop] could not be given to [shop]");
});

test('an error never repeats the password of the statement', function () {
    // As the client of MariaDB writes it.
    $error = "--------------\nCREATE USER 'shop'@'%' IDENTIFIED BY 'given-secret'\n--------------\n\nERROR 1396 (HY000) at line 1: Operation CREATE USER failed near 'given-secret'";
    $this->fakeDatabaseServer(databaseAddon(AddonType::MariaDb), answer: fn (string $sql) => str_starts_with($sql, 'CREATE USER') ? Process::result(errorOutput: $error, exitCode: 1) : null);

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'shop', 'shop', 'given-secret'))
        ->toThrow(DockyardException::class, "The user [shop] could not be created:\nERROR 1396 (HY000) at line 1: Operation CREATE USER failed near '***'");
});

test('credentials changed after the data was created give a clear error', function (AddonType $type, string $error) {
    $this->fakeDatabaseServer(databaseAddon($type), answer: fn () => Process::result(errorOutput: $error, exitCode: 1));

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'shop'))
        ->toThrow(DockyardException::class, 'db does not accept the credentials in its settings');
})->with([
    'mysql' => [AddonType::MySql, "ERROR 1045 (28000): Access denied for user 'root'@'127.0.0.1' (using password: YES)"],
    'postgres' => [AddonType::Postgres, 'psql: error: connection to server at "127.0.0.1", port 5432 failed: FATAL:  role "nobody" does not exist'],
]);

test('a user changed in the settings that the server does not have gives the same error', function () {
    $this->fakeDatabaseServer(databaseAddon(AddonType::MySql), existing: []);

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'shop'))
        ->toThrow(DockyardException::class, 'db does not accept the credentials in its settings');
});

test('a server that is still starting asks to try again', function (string $error) {
    $this->fakeDatabaseServer(databaseAddon(AddonType::MySql), answer: fn () => Process::result(errorOutput: $error, exitCode: 1));

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'shop'))
        ->toThrow(DockyardException::class, 'db is still starting. Try again in a few seconds.');
})->with([
    'mysql' => "ERROR 2003 (HY000): Can't connect to MySQL server on '127.0.0.1:3306' (111)",
    'postgres' => 'psql: error: connection to server at "127.0.0.1", port 5432 failed: Connection refused',
]);

test('a server that does not answer in time may have done it', function () {
    databaseAddon(AddonType::MySql);
    $this->fakeDocker(['dockyard-addon-db' => ['mysql' => 'running']], [$this->dockerCommand("*'exec' '-T'*") => $this->timesOut()]);

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', 'shop'))
        ->toThrow(DockyardException::class, 'db did not answer within 60 seconds, so it may have been done anyway.');
});
