<?php

use App\Dockyard\Addons\AddonCompose;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Cli\CliScript;
use App\Dockyard\Compose\CustomOverride;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Support\Paths;
use App\Livewire\Addons\Index as AddonsIndex;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\MenuBar\Panel;
use App\Livewire\Projects\Index;
use App\Models\Addon;
use App\Models\AddonDatabase;
use App\Models\Project;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Native\Desktop\Facades\Shell;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Yaml\Yaml;

/*
 * Hostile input: slugs that leave the home, names that break the Caddyfile or
 * the YAML, paths with quotes. A new hostile input is added here.
 */

dataset('hostile slugs', [
    'parent folder' => '../../x',
    'absolute path' => '/etc/passwd',
    'an option' => '--cwd=/tmp',
    'a trailing line break' => "shop\n",
]);

dataset('hostile names', [
    'a shell command' => 'foo; rm -rf /',
    'parent folder' => '../',
    'line break' => "shop\nrm -rf /",
    'quotes' => 'shop"\'`',
]);

beforeEach(function () {
    $this->fakeDocker();
});

/**
 * Write the state, log and lock files Operations::forget() unlinks for an
 * operation named $fileName, wherever a hostile name puts them.
 *
 * @return list<string>
 */
function seedOperationFiles(string $fileName): array
{
    $paths = app(Paths::class);
    $files = [$paths->operation($fileName), $paths->log($fileName), $paths->operationLock($fileName)];

    foreach ($files as $file) {
        File::ensureDirectoryExists(dirname($file));
        file_put_contents($file, 'sentinel');
    }

    return $files;
}

test('a project slug cannot leave the dockyard home', function (string $slug) {
    Livewire::test(Index::class)
        ->call('start', $slug)
        ->call('stop', $slug)
        ->call('restart', $slug);

    Process::assertDidntRun(fn (PendingProcess $p) => str_contains(implode(' ', (array) $p->command), 'artisan'));
    expect(glob(app(Paths::class)->state().'/*'))->toBe([])
        ->and(glob(app(Paths::class)->logs().'/*'))->toBe([]);
})->with('hostile slugs');

test('an operation key cannot leave the dockyard home', function (string $key) {
    expect(fn () => OperationKey::project($key))
        ->toThrow(InvalidArgumentException::class, 'is not a valid operation key');
    expect(fn () => OperationKey::parse("addon:{$key}"))
        ->toThrow(InvalidArgumentException::class, 'is not a valid operation key');
})->with('hostile slugs');

test('a project is never saved with a slug that leaves the dockyard home', function (string $slug) {
    expect(fn () => Project::factory()->create(['slug' => $slug]))
        ->toThrow(InvalidArgumentException::class, 'is not a valid project slug');

    expect(Project::query()->count())->toBe(0);
})->with('hostile slugs');

test('an add-on is never saved with a key that leaves the dockyard home', function (string $key) {
    expect(fn () => Addon::factory()->create(['key' => $key]))
        ->toThrow(InvalidArgumentException::class, 'is not a valid add-on key');

    expect(Addon::query()->count())->toBe(0);
})->with('hostile slugs');

test('a hostile slug in a page address is not found', function (string $slug) {
    $this->get('/projects/'.rawurlencode($slug))->assertNotFound();
    $this->get('/thumbnails/'.rawurlencode($slug))->assertNotFound();
})->with('hostile slugs');

test('the methods that open an address cannot be called by the client', function () {
    $components = collect(File::allFiles(app_path('Livewire')))
        ->map(fn (SplFileInfo $file) => 'App\\Livewire\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()))
        ->filter(fn (string $class) => class_exists($class) && in_array(InteractsWithDesktop::class, class_uses_recursive($class), true));

    $public = $components->flatMap(fn (string $class) => collect(['openUrl', 'openWebsite', 'launch'])
        ->filter(fn (string $method) => (new ReflectionMethod($class, $method))->isPublic())
        ->map(fn (string $method) => "{$class}::{$method}()"));

    expect($components)->not->toBeEmpty()
        ->and($public->values()->all())->toBe([]);
});

test('a forged address sent to the actions that open a page reaches no url handler', function (string $address, bool $app) {
    config(['nativephp-internal.running' => $app]);
    Shell::shouldReceive('openExternal')->never();
    $this->fakeDocker(results: ["'open' *" => Process::result()]);
    $this->linked('shop');
    app(Dockyard::class)->createAddon(AddonType::Mailpit, 'mail');

    Livewire::test(Index::class)->call('openSite', $address)->call('openAddonConsole', $address);

    Process::assertDidntRun(fn (PendingProcess $p) => ($p->command[0] ?? null) === 'open');
})->with([
    'a local file' => 'file:///etc/passwd',
    'another host' => 'https://example.com',
    'a custom scheme' => 'x-apple.systempreferences:',
])->with([
    'in the app' => true,
    'in a browser' => false,
]);

test('a hostile slug opens no site', function (string $slug) {
    Livewire::test(Index::class)->call('openSite', $slug);

    Process::assertDidntRun(fn (PendingProcess $p) => ($p->command[0] ?? null) === 'open');
})->with('hostile slugs');

test('a project name cannot break the generated caddyfile', function (string $name, string $quoted) {
    // A registry edited by hand skips the cleaning link() does.
    $project = Project::factory()->make(['slug' => 'shop', 'name' => $name, 'path' => '/projects/shop']);

    $site = app(CaddyConfig::class)->site($project, 'shop:80', false, ['api' => ['service' => 'api', 'upstream' => 'shop-api:80']]);

    expect($site)->not->toMatch('/^\s*import /m');
    expect($site)->toStartWith("# Managed by Dockyard. Project: {$quoted}\n");
    expect(substr_count($site, "\tvars dockyard_project \"{$quoted}\"\n"))->toBe(1);
    expect(substr_count($site, "\tvars dockyard_project \"{$quoted} · api\"\n"))->toBe(1);
})->with([
    'trailing backslash' => ['shop\\', 'shop'],
    'line break' => ["shop\nimport /etc/passwd", 'shop import /etc/passwd'],
    'double quote' => ['shop" import /etc/passwd', 'shop import /etc/passwd'],
    'braces' => ['shop {env.HOME}', 'shop env.HOME'],
    'backtick' => ['shop`import`', 'shopimport'],
]);

test('a project path cannot break the generated caddyfile', function () {
    $project = Project::factory()->make(['slug' => 'shop', 'name' => 'shop', 'path' => "/projects/shop\nimport /etc/passwd"]);

    $site = app(CaddyConfig::class)->site($project, 'shop:80', false);

    expect($site)->not->toMatch('/^\s*import /m');
    expect($site)->toContain("# Path: /projects/shop import /etc/passwd\n");
});

test('the actions of the projects page launch nothing for a hostile slug', function (string $slug) {
    $this->fakeDocker(results: $this->operationLaunches());
    $this->linked('shop');
    $files = seedOperationFiles("project.{$slug}");

    Livewire::test(Index::class)
        ->call('start', $slug)
        ->call('stop', $slug)
        ->call('restart', $slug)
        ->call('discard', $slug)
        ->call('showOperationLog', "project:{$slug}")
        ->assertSet('viewingOperationLog', false)
        ->assertHasNoErrors();

    $this->assertOperationNotLaunched();
    expect($files)->each->toBeFile();
})->with('hostile names');

test('the actions of the add-ons page launch nothing for a hostile key', function (string $key) {
    $this->fakeDocker(results: $this->operationLaunches());
    $files = seedOperationFiles("addon.{$key}");

    Livewire::test(AddonsIndex::class)
        ->call('manage', $key)
        ->assertSet('selected', null)
        ->call('start', $key)
        ->call('stop', $key)
        ->call('restart', $key)
        ->call('discard', $key)
        ->call('showOperationLog', "addon:{$key}")
        ->assertSet('viewingOperationLog', false)
        ->assertHasNoErrors();

    $this->assertOperationNotLaunched();
    expect($files)->each->toBeFile();
})->with('hostile names');

test('the actions of the menu bar launch and open nothing for a hostile slug', function (string $slug) {
    $this->fakeDocker(results: $this->operationLaunches());
    $this->linked('shop');

    Livewire::test(Panel::class)
        ->call('toggleProject', $slug)
        ->call('toggleAddon', $slug)
        ->call('openProject', $slug)
        ->call('openAddon', $slug)
        ->assertNoRedirect()
        ->assertHasNoErrors();

    $this->assertOperationNotLaunched();
})->with('hostile names');

test('a project name cannot break the custom override template', function (string $name, string $service) {
    $project = Project::factory()->withWebService($service)->make(['slug' => 'shop', 'name' => $name, 'path' => '/projects/shop']);
    $custom = app(CustomOverride::class);

    $template = file_get_contents($custom->ensure($project));

    expect(Yaml::parse($template))->toBeNull();
    expect($custom->activeFile('shop'))->toBeNull();
})->with([
    'line break in the name' => ["shop\nservices:\n  web:\n    privileged: true", 'web'],
    'line break in the service' => ['shop', "web\nservices:"],
]);

test('an add-on cannot break its compose file', function (string $value) {
    // A registry edited by hand skips the rules of the credentials.
    $password = Addon::factory()->make(['key' => 'db', 'type' => AddonType::MySql, 'credentials' => ['database' => $value, 'username' => $value, 'password' => $value, 'root_password' => $value]]);
    $bucket = Addon::factory()->make(['key' => 's3', 'type' => AddonType::RustFs, 'ports' => ['main' => 9000, 'web' => 9001], 'credentials' => ['username' => $value, 'password' => $value, 'bucket' => $value]]);
    $services = function (Addon $addon): array {
        app(AddonCompose::class)->write($addon);

        return Yaml::parseFile(app(Paths::class)->addonCompose($addon->key))['services'];
    };

    $mysql = $services($password)['mysql'];
    $rustfs = $services($bucket)['rustfs'];

    expect($mysql['environment'])->toBe(['MYSQL_ROOT_PASSWORD' => $value, 'MYSQL_DATABASE' => $value, 'MYSQL_USER' => $value, 'MYSQL_PASSWORD' => $value])
        ->and($mysql)->not->toHaveKey('privileged')
        ->and($rustfs['entrypoint'])->toBe(['sh', '-c', 'mkdir -p /data/'.escapeshellarg($value).' && exec /etc/rustfs/entrypoint.sh rustfs']);
})->with([
    'line break' => "x\n    privileged: true",
    'double quote' => '" && reboot "',
    'single quote' => "'; reboot; '",
    'comment' => 'x # y',
    'mapping' => 'a: b',
    'a placeholder' => '{{ root_password }}',
    'backslash' => 'x\\',
]);

test('a database, a user or a password that could leave its quotes is refused before anything runs', function (AddonType $type, string $field, string $value) {
    $addon = app(Dockyard::class)->createAddon($type, 'db');
    $this->fakeDatabaseServer($addon);
    $input = [...['database' => 'shop', 'username' => 'shop', 'password' => 'secret'], ...[$field => $value]];

    expect(fn () => app(Dockyard::class)->createAddonDatabase('db', ...$input))->toThrow(DockyardException::class)
        ->and($this->databaseStatements)->toBe([])
        ->and(AddonDatabase::query()->count())->toBe(0);
})->with([AddonType::MySql, AddonType::MariaDb, AddonType::Postgres])->with([
    'database, backtick' => ['database', 'x`; DROP DATABASE mysql; --'],
    'database, double quote' => ['database', 'x"; DROP DATABASE postgres; --'],
    'database, backslash of the client' => ['database', 'x\\! reboot'],
    'database, wildcard' => ['database', '%'],
    'database, option' => ['database', '--help'],
    'database, trailing line break' => ['database', "shop\n"],
    'database, empty' => ['database', ''],
    'database, too long' => ['database', str_repeat('a', 65)],
    'user, single quote' => ['username', "x'@'%' IDENTIFIED BY 'y"],
    'user, double quote' => ['username', 'x" SUPERUSER; --'],
    'user, trailing line break' => ['username', "shop\n"],
    'user, too long' => ['username', str_repeat('a', 65)],
    'password, single quote' => ['password', "x'; DROP DATABASE mysql; --"],
    'password, backslash' => ['password', 'x\\'],
    'password, line break' => ['password', "x\nDROP DATABASE mysql;"],
    'password, too long' => ['password', str_repeat('a', 129)],
]);

test('each engine has its own longest names', function (AddonType $type, int $database, int $user) {
    $this->fakeDatabaseServer(app(Dockyard::class)->createAddon($type, 'db'));
    $dockyard = app(Dockyard::class);

    $dockyard->assertCanCreateAddonDatabase('db', str_repeat('a', $database), str_repeat('a', $user));

    expect(fn () => $dockyard->assertCanCreateAddonDatabase('db', str_repeat('a', $database + 1)))->toThrow(DockyardException::class, "{$database} characters")
        ->and(fn () => $dockyard->assertCanCreateAddonDatabase('db', 'shop', str_repeat('a', $user + 1)))->toThrow(DockyardException::class, "{$user} characters");
})->with([
    'mysql' => [AddonType::MySql, 64, 32],
    'mariadb' => [AddonType::MariaDb, 64, 64],
    'postgres' => [AddonType::Postgres, 63, 63],
]);

test('an administrator password edited by hand never becomes a statement', function (string $value) {
    $addon = app(Dockyard::class)->createAddon(AddonType::MySql, 'db');
    $addon->update(['credentials' => [...$addon->credentials, 'root_password' => $value]]);
    $this->fakeDatabaseServer($addon);

    app(Dockyard::class)->createAddonDatabase('db', 'shop');

    // The first line is the password, and what follows is a statement of Dockyard.
    Process::assertRan(fn (PendingProcess $p) => str_starts_with((string) $p->input, "xDROP DATABASE mysql;\nSELECT count(*)"));
    expect($this->databaseStatements)->each->not->toStartWith('DROP');
})->with(['line break' => "x\nDROP DATABASE mysql;", 'carriage return' => "x\r\nDROP DATABASE mysql;"]);

test('the cli script keeps paths with quotes and spaces intact', function (string $path) {
    // A fake artisan that prints what the script hands it, in a folder named $path.
    $folder = $this->projectFolder('cli').$path;
    File::ensureDirectoryExists($folder);
    file_put_contents($folder.'/artisan', "printf '%s|%s|%s|%s|%s' \"\$DOCKYARD_HOME\" \"\$LARAVEL_STORAGE_PATH\" \"\$DB_DATABASE\" \"\$0\" \"\$1\"");
    file_put_contents($folder.'/dockyard', CliScript::render('/bin/sh', $folder.'/artisan', $path, $path, $path));

    $run = new Symfony\Component\Process\Process(['sh', $folder.'/dockyard', 'list'], env: ['DOCKYARD_HOME' => false]);
    $run->mustRun();

    expect($run->getOutput())->toBe("{$path}|{$path}|{$path}|{$folder}/artisan|dockyard:list");
})->with([
    'single quote' => "/Users/jane/it's here",
    'spaces' => '/Users/jane/My Projects',
]);
