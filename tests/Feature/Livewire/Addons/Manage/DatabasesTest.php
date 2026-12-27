<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Livewire\Addons\Index;
use App\Livewire\Addons\Manage\Databases;
use App\Models\Addon;
use App\Models\AddonDatabase;
use App\View\Toast;
use Illuminate\Support\Facades\Process;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * A running database add-on named `db`, with known passwords.
 */
function runningDatabaseAddon(AddonType $type = AddonType::MySql): Addon
{
    test()->fakeDocker(results: test()->operationLaunches());
    $addon = app(Dockyard::class)->createAddon($type, 'db', credentials: ['password' => 'user-secret', 'root_password' => 'root-secret']);
    dockerNowSees(['dockyard-addon-db' => [$type->value => 'running']]);

    return $addon;
}

/**
 * Docker with these containers from now on, whatever it said before.
 *
 * @param  array<string, array<string, string>>  $containers
 * @param  array<string, mixed>  $results
 */
function dockerNowSees(array $containers, array $results = []): void
{
    test()->fakeDocker($containers, [...$results, ...test()->operationLaunches()]);
    app(Docker::class)->forgetCache();
}

/**
 * Everything of $component the browser sends back: its snapshot and the
 * ones of the components it mounts.
 */
function snapshotsOf(Testable $component): string
{
    preg_match_all('/wire:snapshot="([^"]*)"/', $component->html(), $nested);

    return json_encode($component->__get('snapshot')).html_entity_decode(implode($nested[1]));
}

test('the section lists the initial database and the created ones, each with its user', function () {
    $addon = runningDatabaseAddon();
    AddonDatabase::factory()->for($addon)->withUser('blog_app')->create(['name' => 'blog']);

    Livewire::test(Databases::class, ['addon' => 'db', 'client' => 'TablePlus'])
        ->assertSeeInOrder(['dockyard', 'Inicial', 'blog', 'blog_app'])
        ->assertSee('Conexión de dockyard')
        ->assertSee('Abrir la base de datos blog en TablePlus')
        ->assertSee('Eliminar blog')
        ->assertDontSee('Eliminar dockyard');
});

test('a client that does not open the add on leaves no button for it', function () {
    runningDatabaseAddon();

    Livewire::test(Databases::class, ['addon' => 'db'])->assertDontSee('Abrir ');
});

test('the connection of a database shows the credentials of its user', function () {
    $addon = runningDatabaseAddon();
    AddonDatabase::factory()->for($addon)->withUser('blog_app', 'blog-secret')->create(['name' => 'blog']);

    Livewire::test(Databases::class, ['addon' => 'db'])
        ->assertDontSee('blog-secret')
        ->call('showConnection', 'blog')
        ->assertSet('showingConnection', true)
        ->assertSeeText('DB_DATABASE=blog')
        ->assertSeeText('DB_USERNAME=blog_app')
        ->assertSeeText('DB_PASSWORD=blog-secret');
});

test('no password is in what the browser sends back', function () {
    $addon = runningDatabaseAddon();
    AddonDatabase::factory()->for($addon)->withUser('blog_app', 'blog-secret')->create(['name' => 'blog']);

    $snapshots = snapshotsOf(Livewire::test(Databases::class, ['addon' => 'db'])->call('showConnection', 'blog'));

    expect($snapshots)->toContain('addons.manage.connection')
        ->not->toContain('blog-secret')
        ->not->toContain('user-secret')
        ->not->toContain('root-secret');
});

test('the administrator of mysql and mariadb shows its own credentials', function (AddonType $type) {
    runningDatabaseAddon($type);

    Livewire::test(Databases::class, ['addon' => 'db', 'client' => 'TablePlus'])
        ->assertSee('Abrir en TablePlus como administrador')
        ->assertSee('Mostrar Contraseña')
        ->assertSee('root-secret');
})->with([AddonType::MySql, AddonType::MariaDb]);

test('postgresql says its user is the administrator, without its credentials again', function () {
    runningDatabaseAddon(AddonType::Postgres);

    Livewire::test(Databases::class, ['addon' => 'db', 'client' => 'TablePlus'])
        ->assertSee('En PostgreSQL es el usuario del complemento, dockyard')
        ->assertDontSee('Abrir en TablePlus como administrador')
        ->assertDontSee('user-secret');
});

test('creating a database launches an operation of the add on', function (string $username, array $command) {
    runningDatabaseAddon();

    Livewire::test(Databases::class, ['addon' => 'db'])
        ->call('startCreating')
        ->set('newDatabase', 'shop')
        ->set('newUsername', $username)
        ->call('create')
        ->assertHasNoErrors()
        ->assertSet('creating', false)
        ->assertDispatched(Index::CHANGED);

    $this->assertOperationLaunched(OperationKey::addon('db'), $command);
    expect(app(Operations::class)->state(OperationKey::addon('db'))->target)->toBe('shop');
})->with([
    'the add-on user' => ['', ['dockyard:db', '--', 'create', 'db', 'shop']],
    'another user' => ['shop_app', ['dockyard:db', '--user=shop_app', '--', 'create', 'db', 'shop']],
]);

test('a refused value stays in the dialog with the reason on its field', function (string $database, string $username, string $field, string $reason) {
    $addon = runningDatabaseAddon();
    AddonDatabase::factory()->for($addon)->create(['name' => 'taken']);

    Livewire::test(Databases::class, ['addon' => 'db'])
        ->call('startCreating')
        ->set('newDatabase', $database)
        ->set('newUsername', $username)
        ->call('create')
        ->assertHasErrors($field)
        ->assertSee($reason)
        ->assertSet('creating', true);

    $this->assertOperationNotLaunched();
})->with([
    'no name' => ['', '', 'newDatabase', 'Escribe el nombre de la base de datos.'],
    'a taken name' => ['taken', '', 'newDatabase', 'ya existe en db'],
    'an option' => ['--force', '', 'newDatabase', 'solo puede tener letras'],
    'sql in the name' => ['shop`; DROP DATABASE dockyard; --', '', 'newDatabase', 'solo puede tener letras'],
    'a user mysql would cut' => ['shop', str_repeat('u', 33), 'newUsername', 'puede tener 32 caracteres'],
    'sql in the user' => ['shop', "a'@'%", 'newUsername', 'El usuario solo puede tener'],
]);

test('the form opens empty again after a refused value', function () {
    runningDatabaseAddon();

    Livewire::test(Databases::class, ['addon' => 'db'])
        ->set('newDatabase', '--force')
        ->call('create')
        ->assertHasErrors('newDatabase')
        ->call('startCreating')
        ->assertHasNoErrors()
        ->assertSet('newDatabase', '');
});

test('removing a database asks first and says what happens to its user', function (?string $sharedWith, string $consequence) {
    $addon = runningDatabaseAddon();
    AddonDatabase::factory()->for($addon)->withUser('shop_app')->create(['name' => 'shop']);

    if ($sharedWith !== null) {
        AddonDatabase::factory()->for($addon)->withUser('shop_app')->create(['name' => $sharedWith]);
    }

    $component = Livewire::test(Databases::class, ['addon' => 'db'])
        ->call('confirmRemove', 'shop')
        ->assertSet('confirmingRemove', true)
        ->assertSee('¿Eliminar la base de datos shop?')
        ->assertSee($consequence);

    $this->assertOperationNotLaunched();

    $component->call('remove')->assertSet('confirmingRemove', false)->assertDispatched(Index::CHANGED);

    $this->assertOperationLaunched(OperationKey::addon('db'), ['dockyard:db', '--', 'remove', 'db', 'shop']);
    expect(app(Operations::class)->state(OperationKey::addon('db'))->target)->toBe('shop');
})->with([
    'its user goes too' => [null, 'con su usuario shop_app'],
    'another database uses its user' => ['blog', 'Su usuario shop_app se conserva'],
]);

test('only a database dockyard created can be removed', function (string $database) {
    runningDatabaseAddon();

    Livewire::test(Databases::class, ['addon' => 'db'])
        ->call('confirmRemove', $database)
        ->assertSet('selected', null)
        ->assertSet('confirmingRemove', false)
        ->assertDispatched(Toast::EVENT)
        ->call('remove');

    $this->assertOperationNotLaunched();
})->with(['the initial one' => 'dockyard', 'one of the server' => 'mysql', 'an option' => '--force', 'a path' => '../../etc']);

test('the browser cannot name another database behind the confirmation', function () {
    runningDatabaseAddon();

    expect(fn () => Livewire::test(Databases::class, ['addon' => 'db'])->set('selected', 'mysql'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('the connection of a database that is not in the registry is not shown', function (string $database) {
    $addon = runningDatabaseAddon();
    AddonDatabase::factory()->for($addon)->create(['name' => '10']);

    Livewire::test(Databases::class, ['addon' => 'db'])
        ->call('showConnection', $database)
        ->assertSet('showingConnection', false)
        ->assertSet('selected', null);
})->with(['unknown' => 'mysql', 'sql' => "' OR 1=1", 'a number equal to one of them' => '010']);

test('nothing is created or removed while the add on cannot take it, and the section says why', function (Closure $given, bool $busy, string $reason) {
    $addon = runningDatabaseAddon();
    AddonDatabase::factory()->for($addon)->create(['name' => 'shop']);
    $given();

    Livewire::test(Databases::class, ['addon' => 'db', 'busy' => $busy])
        ->assertSee($reason)
        ->call('startCreating')
        ->set('newDatabase', 'blog')
        ->call('create')
        ->assertSet('creating', true)
        ->call('confirmRemove', 'shop')
        ->call('remove')
        ->assertSet('confirmingRemove', false)
        ->assertDispatched(Toast::EVENT);

    $this->assertOperationNotLaunched();
})->with([
    'stopped' => [fn () => dockerNowSees([]), false, 'Inicia db para crear, abrir o eliminar sus bases de datos.'],
    'restarting' => [fn () => dockerNowSees(['dockyard-addon-db' => ['mysql' => 'restarting']]), false, 'db se reinicia en bucle: sus logs dicen por qué.'],
    'busy' => [fn () => null, true, 'cuando termine la operación en curso'],
    'without docker' => [fn () => dockerNowSees([], [test()->dockerCommand() => Process::result(exitCode: 1)]), false, 'Docker no responde.'],
]);

test('an operation the terminal started meanwhile is not doubled', function () {
    runningDatabaseAddon();
    $component = Livewire::test(Databases::class, ['addon' => 'db'])->call('startCreating')->set('newDatabase', 'shop');
    $this->startOperation(OperationKey::addon('db'), OperationLabel::Restarting);

    $component->call('create')->assertOk();

    $this->assertOperationNotLaunched();
});

test('a database removed elsewhere takes its connection away', function () {
    $addon = runningDatabaseAddon();
    $database = AddonDatabase::factory()->for($addon)->create(['name' => 'shop']);
    $component = Livewire::test(Databases::class, ['addon' => 'db'])->call('showConnection', 'shop')->assertSeeText('DB_DATABASE=shop');
    $database->delete();

    $component->call('refreshState')->assertOk()->assertDontSeeText('DB_DATABASE=shop');
});
