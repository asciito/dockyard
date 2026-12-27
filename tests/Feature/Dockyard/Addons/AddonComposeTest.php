<?php

use App\Dockyard\Addons\AddonCompose;
use App\Dockyard\Addons\Addons;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Stubs;
use App\Dockyard\Support\Warnings;
use App\Models\Addon;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->fakeDocker();
});

/**
 * Publish the stubs and replace $search by $replacement in the one of $type,
 * as the user would.
 */
function editAddonStub(AddonType $type, string $search, string $replacement): void
{
    app(Stubs::class)->publish();
    $stub = app(Paths::class)->stub("addons/{$type->value}.stub");
    file_put_contents($stub, str_replace($search, $replacement, file_get_contents($stub)));
}

// A difference here, even in the quotes, is a file that changes on every Mac
// with an update: Compose creates the container again when it means something else.
test('the compose file of each type is, byte for byte, the expected one', function (AddonType $type) {
    $credentials = ['database' => 'shop', 'username' => 'shop.user', 'password' => 'p#ss: {w}0rd!', 'root_password' => '12345', 'bucket' => 'shop-files'];
    $addon = Addon::factory()->make([
        'key' => "{$type->value}-1",
        'name' => "my-{$type->value}",
        'type' => $type,
        'version' => '1.2.3',
        'ports' => ['main' => 41000, 'web' => 41001],
        'credentials' => array_intersect_key($credentials, $type->credentialFields()),
    ]);

    app(AddonCompose::class)->write($addon);

    expect(file_get_contents(app(Paths::class)->addonCompose($addon->key)))
        ->toBe(file_get_contents(base_path("tests/Fixtures/addons/{$type->value}.yml")));
})->with(AddonType::cases());

test('an edited stub reaches the add-on the next time it starts', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::MySql, 'db');
    editAddonStub(AddonType::MySql, 'image: {{ image }}', "image: 'my-registry/mysql:8'\n    mem_limit: 1g");

    $addons->start('db');

    expect(Yaml::parseFile(app(Paths::class)->addonCompose('db'))['services']['mysql'])
        ->toMatchArray(['image' => 'my-registry/mysql:8', 'mem_limit' => '1g']);
    $this->assertComposeRan('dockyard-addon-db', ['up', '-d', '--remove-orphans']);
});

test('with a broken stub, an add-on is neither created nor changed', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::Redis, 'cache');
    $compose = file_get_contents(app(Paths::class)->addonCompose('cache'));
    editAddonStub(AddonType::Redis, '{{ password }}', 'secret');

    expect(fn () => $addons->create(AddonType::Redis, 'other'))->toThrow(DockyardException::class, 'it lacks {{ password }}')
        ->and(fn () => $addons->update('cache', ['name' => 'renamed']))->toThrow(DockyardException::class, 'addons/redis.stub]')
        ->and(Addon::query()->pluck('name')->all())->toBe(['cache'])
        ->and(file_get_contents(app(Paths::class)->addonCompose('cache')))->toBe($compose);
});

test('with a broken stub, an add-on is not stopped to be started again, nor loses its data', function (string $action) {
    $addons = app(Addons::class);
    $addons->create(AddonType::Redis, 'cache');
    editAddonStub(AddonType::Redis, 'services:', 'services');

    expect(fn () => $addons->{$action}('cache'))->toThrow(DockyardException::class, 'it is not valid YAML');

    $this->assertComposeDidntRun('dockyard-addon-cache');
})->with(['restart', 'reset', 'start']);

test('with a broken stub, an add-on can still be stopped and removed', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::Redis, 'cache');
    editAddonStub(AddonType::Redis, 'services:', 'services');

    $addons->stop('cache');
    $addons->remove('cache');

    expect(Addon::query()->count())->toBe(0);
});

test('syncing skips the add-ons with a broken stub, with a warning, and writes the others', function () {
    $addons = app(Addons::class);
    $addons->create(AddonType::Redis, 'cache');
    $addons->create(AddonType::Postgres, 'db');
    $paths = app(Paths::class);
    $cache = file_get_contents($paths->addonCompose('cache'));
    unlink($paths->addonCompose('db'));
    editAddonStub(AddonType::Redis, '{{ volume }}', 'data');

    $addons->sync();

    expect(file_get_contents($paths->addonCompose('cache')))->toBe($cache)
        ->and($paths->addonCompose('db'))->toBeFile()
        ->and(implode(inEnglish(app(Warnings::class)->pull())))->toContain('addons/redis.stub] cannot be used: it lacks {{ volume }}.');
});
