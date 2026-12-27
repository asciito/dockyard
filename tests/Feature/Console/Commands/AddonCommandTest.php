<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Paths;
use App\Models\AddonDatabase;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('addon create registers an add on of the type with the given name and port', function () {
    $this->artisan('dockyard:addon', ['action' => 'create', 'addon' => 'postgres', '--name' => 'db', '--port' => 5433])
        ->expectsOutputToContain('Created db (PostgreSQL) on 127.0.0.1:5433')
        ->assertSuccessful();

    expect(app(Dockyard::class)->addon('db')->mainPort())->toBe(5433);
});

test('addon create refuses a port out of range', function () {
    $this->artisan('dockyard:addon', ['action' => 'create', 'addon' => 'redis', '--port' => '70000'])
        ->expectsOutputToContain('The port must be between 1 and 65535.')
        ->assertFailed();

    expect(app(Dockyard::class)->addons())->toBeEmpty();
});

test('addon create with an unknown type lists the types', function () {
    $this->artisan('dockyard:addon', ['action' => 'create', 'addon' => 'oracle'])
        ->expectsOutputToContain('Choose a type: mysql')
        ->assertFailed();
});

test('addon actions find the add on by its name', function (string $action, array $args) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    $this->artisan('dockyard:addon', ['action' => $action, 'addon' => 'cache', '--operation' => 'addon:cache'])->assertSuccessful();

    $this->assertComposeRan('dockyard-addon-cache', $args);
})->with([
    'up' => ['up', ['up', '-d', '--remove-orphans']],
    'down' => ['down', ['down', '--remove-orphans', '--timeout', '10']],
    'remove' => ['remove', ['down', '--remove-orphans', '--timeout', '5']],
]);

test('addon actions say what they did', function (array $arguments, string $result) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache', ports: ['main' => 6380]);

    $this->artisan('dockyard:addon', ['addon' => 'cache', ...$arguments])
        ->expectsOutputToContain($result)
        ->assertSuccessful();
})->with([
    'up' => [['action' => 'up'], 'cache is running on 127.0.0.1:6380.'],
    'down' => [['action' => 'down'], 'cache stopped.'],
    'restart' => [['action' => 'restart'], 'cache restarted on 127.0.0.1:6380.'],
    'reset' => [['action' => 'reset', '--force' => true], 'cache started again with empty data.'],
    'remove' => [['action' => 'remove'], 'cache removed. Its data volume stays: remove it with --purge.'],
    'remove --purge' => [['action' => 'remove', '--purge' => true, '--force' => true], 'cache removed, with its data.'],
]);

test('removing an add on as an operation leaves nothing of it behind', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    app(Operations::class)->dispatch(OperationKey::addon('cache'), OperationLabel::Removing, ['dockyard:addon', '--', 'remove', 'cache']);

    $this->artisan('dockyard:addon', ['action' => 'remove', 'addon' => 'cache', '--operation' => 'addon:cache', '--purge' => true])->assertSuccessful();

    expect(app(Dockyard::class)->addon('cache'))->toBeNull()
        ->and(app(Paths::class)->operation('addon.cache'))->not->toBeFile()
        ->and(app(Paths::class)->log('addon.cache'))->not->toBeFile();
});

test('addon actions fail for an unknown add on', function () {
    $this->artisan('dockyard:addon', ['action' => 'up', 'addon' => 'nope', '--operation' => 'addon:nope'])
        ->expectsOutputToContain('No add-on is named [nope].')
        ->assertFailed();

    expect(app(Operations::class)->state(OperationKey::addon('nope'))->successful)->toBeFalse();
});

test('addon with an unknown action lists the actions', function () {
    $this->artisan('dockyard:addon', ['action' => 'explode'])
        ->expectsOutputToContain('Unknown action.')
        ->assertFailed();
});

test('addon without an action lists the add ons', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache', ports: ['main' => 16379]);

    $this->artisan('dockyard:addon', ['--json' => true])
        ->expectsOutputToContain('"name": "cache"')
        ->assertSuccessful();
});

test('addon list with no add ons says so', function () {
    $this->artisan('dockyard:addon', ['action' => 'ls'])
        ->expectsOutputToContain('No add-ons yet.')
        ->assertSuccessful();
});

test('addon list prints the add ons as json', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache', ports: ['main' => 16379]);

    $this->artisan('dockyard:addon', ['action' => 'list', '--json' => true])
        ->expectsOutputToContain('"name": "cache"')
        ->expectsOutputToContain('"state": "stopped"')
        ->expectsOutputToContain('"start_on_launch": false')
        ->assertSuccessful();
});

test('addon list says that an add on keeps restarting', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $this->fakeDocker(['dockyard-addon-cache' => ['redis' => 'restarting']]);
    app(Docker::class)->forgetCache();

    $this->artisan('dockyard:addon', ['action' => 'list'])
        ->expectsOutputToContain('partial (1 restarting)')
        ->assertSuccessful();
});

test('addon show gives the connection from containers and from the mac, with the credentials', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::MySql, 'db', ports: ['main' => 13306]);
    $password = $addon->credentials['password'];

    $this->artisan('dockyard:addon', ['action' => 'show', 'addon' => 'db'])
        ->expectsOutputToContain('From containers')
        ->expectsOutputToContain('DB_HOST=db')
        ->expectsOutputToContain('From your Mac')
        ->expectsOutputToContain('DB_PORT=13306')
        ->expectsOutputToContain($password)
        ->assertSuccessful();
});

test('addon show gives the administrator of a database and the databases created in it', function (AddonType $type, array $administrator) {
    $addon = app(Dockyard::class)->createAddon($type, 'db', ports: ['main' => 13306], credentials: ['password' => 'user-secret', 'root_password' => 'root-secret']);
    AddonDatabase::factory()->for($addon)->withUser('shop', 'shop-secret')->create(['name' => 'shop']);

    Artisan::call('dockyard:addon', ['action' => 'show', 'addon' => ['db'], '--json' => true]);
    $json = json_decode(Artisan::output(), true);
    Artisan::call('dockyard:addon', ['action' => 'show', 'addon' => ['db']]);
    $text = Artisan::output();

    expect($json['administrator'])->toBe($administrator)
        ->and($json['databases'])->toHaveCount(1)
        ->and($json['databases'][0]['mac_url'])->toEndWith('://shop:shop-secret@127.0.0.1:13306/shop')
        ->and($text)->toContain('Administrator', $administrator['mac_url'], 'Database shop', $json['databases'][0]['network_url']);
})->with([
    'mysql' => [AddonType::MySql, ['database' => 'dockyard', 'username' => 'root', 'password' => 'root-secret', 'network_url' => 'mysql://root:root-secret@db:3306/dockyard', 'mac_url' => 'mysql://root:root-secret@127.0.0.1:13306/dockyard']],
    'postgres' => [AddonType::Postgres, ['database' => 'dockyard', 'username' => 'dockyard', 'password' => 'user-secret', 'network_url' => 'postgresql://dockyard:user-secret@db:5432/dockyard', 'mac_url' => 'postgresql://dockyard:user-secret@127.0.0.1:13306/dockyard']],
]);

test('addon show prints json', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache', ports: ['main' => 16379]);

    $this->artisan('dockyard:addon', ['action' => 'show', 'addon' => 'cache', '--json' => true])
        ->expectsOutputToContain('"name": "cache"')
        ->expectsOutputToContain('"host": "cache"')
        ->expectsOutputToContain('"port": 16379')
        ->expectsOutputToContain('"REDIS_HOST": "127.0.0.1"')
        ->assertSuccessful();
});

test('addon actions that delete data ask first', function (array $arguments, array $down, string $question, string $answer, bool $deleted) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    $this->artisan('dockyard:addon', ['addon' => 'cache', ...$arguments])
        ->expectsOutputToContain('data volume')
        ->expectsConfirmation($question, $answer)
        ->assertSuccessful();

    $deleted
        ? $this->assertComposeRan('dockyard-addon-cache', $down)
        : $this->assertComposeDidntRun('dockyard-addon-cache');
})->with([
    'reset' => [['action' => 'reset'], ['down', '--remove-orphans', '--timeout', '10', '--volumes'], 'Delete the data of cache?'],
    'remove with purge' => [['action' => 'remove', '--purge' => true], ['down', '--remove-orphans', '--timeout', '5', '--volumes'], 'Remove cache and delete its data?'],
])->with(['confirmed' => ['yes', true], 'declined' => ['no', false]]);

test('addon actions that delete data need force without a terminal', function (array $arguments, array $down) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    $this->artisan('dockyard:addon', ['addon' => 'cache', '--no-interaction' => true, ...$arguments])
        ->expectsOutputToContain('Run it again with --force to go ahead.')
        ->assertFailed();
    $this->assertComposeDidntRun('dockyard-addon-cache');

    $this->artisan('dockyard:addon', ['addon' => 'cache', '--no-interaction' => true, '--force' => true, ...$arguments])->assertSuccessful();

    $this->assertComposeRan('dockyard-addon-cache', $down);
})->with([
    'reset' => [['action' => 'reset'], ['down', '--remove-orphans', '--timeout', '10', '--volumes']],
    'remove with purge' => [['action' => 'remove', '--purge' => true], ['down', '--remove-orphans', '--timeout', '5', '--volumes']],
]);

test('removing an add on and keeping its data does not ask', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');

    $this->artisan('dockyard:addon', ['action' => 'remove', 'addon' => 'cache', '--no-interaction' => true])->assertSuccessful();

    expect(app(Dockyard::class)->addon('cache'))->toBeNull();
});

test('addon actions from the terminal do not change an add on the app is working on', function (array $arguments) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $this->startOperation(OperationKey::addon('cache'));

    $this->artisan('dockyard:addon', ['addon' => 'cache', '--force' => true, ...$arguments])
        ->expectsOutputToContain('Dockyard is already working on cache. Try again when it finishes.')
        ->assertFailed();

    $this->assertComposeDidntRun('dockyard-addon-cache');
    expect(app(Dockyard::class)->addon('cache'))->not->toBeNull();
})->with([
    'up' => [['action' => 'up']],
    'down' => [['action' => 'down']],
    'restart' => [['action' => 'restart']],
    'reset' => [['action' => 'reset']],
    'remove' => [['action' => 'remove']],
    'remove with purge' => [['action' => 'remove', '--purge' => true]],
]);

test('addon create from the terminal does not create an add on the app is creating with that name', function () {
    $this->startOperation(OperationKey::addon('db'), OperationLabel::Adding);

    $this->artisan('dockyard:addon', ['action' => 'create', 'addon' => 'postgres', '--name' => 'db'])
        ->expectsOutputToContain('Dockyard is already working on db.')
        ->assertFailed();

    expect(app(Dockyard::class)->addons())->toBeEmpty();
});

test('addon create run by the app goes ahead under the lock of its operation', function () {
    $this->artisan('dockyard:addon', ['action' => 'create', 'addon' => 'postgres', '--name' => 'db', '--operation' => 'addon:db'])
        ->assertSuccessful();

    expect(app(Dockyard::class)->addon('db'))->not->toBeNull();
});

test('addon create with the options the app passes uses the tag and the port, and starts it', function () {
    $this->artisan('dockyard:addon', ['action' => 'create', 'addon' => 'postgres', '--name' => 'db', '--tag' => '16', '--port' => '5440', '--start' => true, '--operation' => 'addon:db'])
        ->expectsOutputToContain('Created db (PostgreSQL) on 127.0.0.1:5440')
        ->expectsOutputToContain('db is running.')
        ->assertSuccessful();

    $addon = app(Dockyard::class)->addon('db');
    expect($addon->version)->toBe('16')
        ->and($addon->mainPort())->toBe(5440);
    $this->assertComposeRan('dockyard-addon-db', ['up', '-d', '--remove-orphans']);
    expect(app(Operations::class)->state(OperationKey::addon('db'))->message?->english())->toBe('db created');
});

test('addon create without --start leaves the add on stopped', function () {
    $this->artisan('dockyard:addon', ['action' => 'create', 'addon' => 'postgres', '--name' => 'db', '--tag' => '16'])->assertSuccessful();

    expect(app(Dockyard::class)->addon('db')->version)->toBe('16');
    $this->assertComposeDidntRun('dockyard-addon-db', 'up');
});
