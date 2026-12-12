<?php

use App\Desktop\ChangeWatcher;
use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Settings;
use App\Dockyard\Support\Paths;
use App\Models\Addon;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\FileOpenCounter;

beforeEach(function () {
    $this->fakeDocker();
});

test('reports a written operation state once', function () {
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    $this->startOperation(OperationKey::project('shop'));

    expect($watcher->changed())->toBeTrue();
    expect($watcher->changed())->toBeFalse();
});

test('rewriting a file with the same contents is not a change', function () {
    $settings = app(Settings::class);
    $settings->update(['editor' => 'code']);
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    $settings->update(['editor' => 'code']);
    expect($watcher->changed())->toBeFalse();

    $settings->update(['editor' => 'zed']);
    expect($watcher->changed())->toBeTrue();
});

test('reads again only the files whose time or size changed', function () {
    $paths = app(Paths::class);
    app(Settings::class)->update(['editor' => 'code']);
    $this->installCa();
    $this->installCertificate('shop');
    $this->installCertificate('blog');
    lastWrittenAMinuteAgo([$paths->config(), $paths->caCertificate(), ...glob($paths->certificateFiles())]);
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    $unchanged = FileOpenCounter::during(fn () => $watcher->changed());
    app(Settings::class)->update(['editor' => 'zed']);
    $edited = FileOpenCounter::during(fn () => expect($watcher->changed())->toBeTrue());

    expect($unchanged)->toBe([])
        ->and($edited)->toBe([$paths->config()]);
});

test('a file rewritten in the second it was read, with the same size, is still a change', function () {
    $file = app(Paths::class)->operation('shop');
    File::ensureDirectoryExists(dirname($file));
    file_put_contents($file, '{"status":"running"}');
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    file_put_contents($file, '{"status":"stopped"}');

    expect($watcher->changed())->toBeTrue();
});

test('reports a project saved in the registry once, even by this process', function () {
    registryDatabaseFile();
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    Project::factory()->create();

    expect($watcher->changed())->toBeTrue();
    expect($watcher->changed())->toBeFalse();
});

test('reports an add-on removed from the registry', function () {
    registryDatabaseFile();
    $addon = Addon::factory()->create();
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    $addon->delete();

    expect($watcher->changed())->toBeTrue();
});

test('reports the registry replaced by another file, and then follows the new one', function () {
    registryDatabaseFile();
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    app(Dockyard::class)->startRegistryFileOver();

    expect($watcher->changed())->toBeTrue();
    Project::factory()->create();
    expect($watcher->changed())->toBeTrue();
});

test('once another process replaces the registry, this process reads the new one', function () {
    registryDatabaseFile();
    $paths = app(Paths::class);
    $empty = $paths->home().'/empty.sqlite';
    DB::connection(DockyardDatabase::CONNECTION)->statement('VACUUM INTO ?', [$empty]);
    Project::factory()->create();
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    replaceRegistryWith($empty);

    expect($watcher->changed())->toBeTrue()
        ->and(Project::count())->toBe(0);
});

test('reports the registry replaced by a file that cannot be read', function () {
    registryDatabaseFile();
    $paths = app(Paths::class);
    $broken = $paths->home().'/broken.sqlite';
    file_put_contents($broken, 'not a database');
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    replaceRegistryWith($broken);

    expect($watcher->changed())->toBeTrue();
});

test('does not create a missing registry, and reports it once it appears', function () {
    $database = app(Paths::class)->database();
    config(['database.connections.dockyard.database' => null]);
    DB::purge(DockyardDatabase::CONNECTION);
    $watcher = app(ChangeWatcher::class);
    $watcher->changed();

    expect($watcher->changed())->toBeFalse()
        ->and($database)->not->toBeFile();

    app(DockyardDatabase::class)->ensureMigrated();
    DB::purge(DockyardDatabase::CONNECTION);

    expect($watcher->changed())->toBeTrue();
});

/**
 * Move the modification time of $files a minute back, as if they had been
 * written before the watcher's first check.
 *
 * @param  list<string>  $files
 */
function lastWrittenAMinuteAgo(array $files): void
{
    foreach ($files as $file) {
        touch($file, time() - 60);
    }
}

/**
 * The registry database as a file in the Dockyard home: a second connection
 * to the tests' in-memory one would open another, empty database.
 */
function registryDatabaseFile(): void
{
    config(['database.connections.dockyard.database' => null]);
    DB::purge(DockyardDatabase::CONNECTION);

    app(DockyardDatabase::class)->ensureMigrated();
}

/**
 * Put $file in the registry's place as another process would: the database
 * and its sidecars are moved aside, and this process's connection is left
 * open on the old file.
 */
function replaceRegistryWith(string $file): void
{
    $database = app(Paths::class)->database();

    foreach (['', '-wal', '-shm'] as $suffix) {
        if (file_exists($database.$suffix)) {
            rename($database.$suffix, $database.'.aside'.$suffix);
        }
    }

    rename($file, $database);
}
