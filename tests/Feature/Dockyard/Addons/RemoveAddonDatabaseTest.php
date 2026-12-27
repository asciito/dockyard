<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Models\Addon;
use App\Models\AddonDatabase;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
    $this->mysql = app(Dockyard::class)->createAddon(AddonType::MySql, 'db');
});

test('removing the last database of a user Dockyard created removes the user', function () {
    AddonDatabase::factory()->for($this->mysql)->withUser('shop')->create(['name' => 'shop']);
    $this->fakeDatabaseServer($this->mysql);

    app(Dockyard::class)->removeAddonDatabase('db', 'shop');

    expect($this->databaseStatements)->toBe(['DROP DATABASE IF EXISTS `shop`;', "DROP USER IF EXISTS 'shop'@'%';"])
        ->and(AddonDatabase::query()->count())->toBe(0);
});

test('removing a database leaves a user that is still needed, without its rights', function (?string $user) {
    $databases = AddonDatabase::factory()->for($this->mysql);
    $databases = $user === null ? $databases : $databases->withUser($user);
    $databases->create(['name' => 'my_shop']);
    $databases->create(['name' => 'blog']);
    $username = $user ?? 'dockyard';
    $this->fakeDatabaseServer($this->mysql, existing: ['dockyard', 'shop']);

    app(Dockyard::class)->removeAddonDatabase('db', 'my_shop');

    expect(last($this->databaseStatements))->toBe("REVOKE ALL PRIVILEGES ON `my\\_shop`.* FROM '{$username}'@'%';")
        ->and(implode($this->databaseStatements))->not->toContain('DROP USER')
        ->and(AddonDatabase::query()->pluck('name')->all())->toBe(['blog']);
})->with(['the add-on user' => null, 'one another database uses' => 'shop']);

test('a postgres database is removed even with something connected to it', function () {
    $postgres = app(Dockyard::class)->createAddon(AddonType::Postgres, 'pg');
    AddonDatabase::factory()->for($postgres)->withUser('shop')->create(['name' => 'shop']);
    $this->fakeDatabaseServer($postgres);

    app(Dockyard::class)->removeAddonDatabase('pg', 'shop');

    expect($this->databaseStatements)->toBe(['DROP DATABASE IF EXISTS "shop" WITH (FORCE);', 'DROP ROLE IF EXISTS "shop";']);
});

test('only what Dockyard created is removed', function (string $database, string $message) {
    $this->fakeDatabaseServer($this->mysql, existing: ['dockyard', 'legacy']);

    expect(fn () => app(Dockyard::class)->removeAddonDatabase('db', $database))->toThrow(DockyardException::class, $message)
        ->and($this->databaseStatements)->toBe([]);
})->with([
    'the initial database' => ['dockyard', '[dockyard] is the database db starts with'],
    'a database created by other means' => ['legacy', 'Dockyard did not create a database named [legacy] in db.'],
]);

// PHP takes two numeric strings with the same value for equal.
test('a database whose name is another way to write the same number is another database', function () {
    AddonDatabase::factory()->for($this->mysql)->withUser('0010')->create(['name' => '010']);
    AddonDatabase::factory()->for($this->mysql)->withUser('10')->create(['name' => 'shop']);
    $this->fakeDatabaseServer($this->mysql, existing: ['dockyard', '0010', '10']);
    $dockyard = app(Dockyard::class);

    expect(fn () => $dockyard->removeAddonDatabase('db', '10'))->toThrow(DockyardException::class, 'Dockyard did not create a database named [10] in db.')
        ->and($this->databaseStatements)->toBe([])
        ->and($dockyard->removesAddonDatabaseUser(AddonDatabase::query()->firstWhere('name', 'shop')))->toBeTrue()
        ->and(fn () => $dockyard->assertCanCreateAddonDatabase('db', '10'))->not->toThrow(DockyardException::class);
});

test('a removal that fails halfway stays registered so it can be repeated', function (string $failing, string $message) {
    AddonDatabase::factory()->for($this->mysql)->withUser('shop')->create(['name' => 'shop']);
    $this->fakeDatabaseServer($this->mysql, answer: fn (string $sql) => str_starts_with($sql, $failing) ? Process::result(errorOutput: 'ERROR 1 (HY000): nope', exitCode: 1) : null);

    expect(fn () => app(Dockyard::class)->removeAddonDatabase('db', 'shop'))->toThrow(DockyardException::class, $message)
        ->and(AddonDatabase::query()->pluck('name')->all())->toBe(['shop']);
})->with([
    'the database' => ['DROP DATABASE', 'The database [shop] could not be removed'],
    'the user' => ['DROP USER', 'The database [shop] was removed, but its user [shop] or its rights remain. Remove it again to finish.'],
]);

test('resetting an add on forgets its databases, whose data is gone, even when it does not start again', function () {
    AddonDatabase::factory()->for($this->mysql)->create();
    $other = AddonDatabase::factory()->create();
    $this->fakeDocker(results: [$this->dockerCommand("*'up'*") => Process::result(exitCode: 1)]);

    expect(fn () => app(Dockyard::class)->resetAddon('db'))->toThrow(DockyardException::class)
        ->and(AddonDatabase::query()->pluck('id')->all())->toBe([$other->id]);
});

test('a reset that cannot delete the data keeps its databases', function () {
    AddonDatabase::factory()->for($this->mysql)->create();
    $this->fakeDocker(results: [$this->dockerCommand("*'--volumes'*") => Process::result(exitCode: 1)]);

    expect(fn () => app(Dockyard::class)->resetAddon('db'))->toThrow(DockyardException::class)
        ->and(AddonDatabase::query()->count())->toBe(1);
});

test('removing an add on forgets its databases', function (string $removal) {
    AddonDatabase::factory()->for($this->mysql)->create();

    app(Dockyard::class)->{$removal}('db');

    expect(AddonDatabase::query()->count())->toBe(0);
})->with(['removeAddon', 'purgeAddon']);

test('renaming an add on keeps its databases', function () {
    AddonDatabase::factory()->for($this->mysql)->create(['name' => 'shop']);

    app(Dockyard::class)->updateAddon('db', ['name' => 'main']);

    expect(app(Dockyard::class)->addonDatabases(Addon::findByKeyOrFail('db'))->pluck('name')->all())->toBe(['dockyard', 'shop']);
});
