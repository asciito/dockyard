<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Models\Project;

/*
 * A registry database that cannot be read leaves a way out (restore a copy or
 * start over), and the unreadable one is set aside, never deleted.
 */

beforeEach(function () {
    $this->fakeDocker();
    $this->registryDatabaseOnDisk();
});

test('a file that is not a database is reported as unreadable', function () {
    $this->unreadableRegistryDatabase();

    expect(app(Dockyard::class)->registryProblem())->toBe('file is not a database');
});

test('a database that opens and passes the check has no problem', function () {
    expect(app(Dockyard::class)->registryProblem())->toBeNull();
});

test('restoring a copy brings its projects back and sets the unreadable database aside', function () {
    $this->travelTo('2026-12-06 15:30:00');
    $this->linked('shop');
    $copy = $this->registryBackup();
    $this->unreadableRegistryDatabase();

    $aside = app(Dockyard::class)->restoreRegistryFile($copy);
    app(Dockyard::class)->sync();

    expect($aside)->toBe($this->home.'/dockyard.damaged-2026-12-06-153000.sqlite')
        ->and(file_get_contents($aside))->toStartWith('not a database')
        ->and(Project::findBySlug('shop'))->not->toBeNull()
        ->and(fileperms($this->home.'/dockyard.sqlite') & 0777)->toBe(0600)
        ->and(app(Paths::class)->site('shop'))->toBeFile();
});

test('the unreadable database is set aside with the time of the user\'s clock', function () {
    $this->travelTo('2026-12-06 16:20:29');
    $this->host->shouldReceive('timezone')->andReturn('America/Mexico_City');
    $this->unreadableRegistryDatabase();

    $aside = app(Dockyard::class)->startRegistryFileOver();

    expect(basename($aside))->toBe('dockyard.damaged-2026-12-06-102029.sqlite');
});

test('restoring leaves the chosen copy as it was', function () {
    $this->linked('shop');
    $copy = $this->registryBackup();
    $before = hash_file('xxh3', $copy);
    $this->unreadableRegistryDatabase();

    app(Dockyard::class)->restoreRegistryFile($copy);

    expect(hash_file('xxh3', $copy))->toBe($before)
        ->and($copy.'-wal')->not->toBeFile();
});

test('a copy dockyard cannot use is refused without touching the unreadable database', function (Closure $copy, string $message) {
    $file = $copy();
    $this->unreadableRegistryDatabase();

    expect(fn () => app(Dockyard::class)->restoreRegistryFile($file))->toThrow(DockyardException::class, $message);

    expect(file_get_contents($this->home.'/dockyard.sqlite'))->toStartWith('not a database')
        ->and(glob($this->home.'/dockyard.*'))->toBe([$this->home.'/dockyard.sqlite']);
})->with([
    'not a database' => [fn () => tap(dirname(config('dockyard.home')).'/notes.txt', fn ($file) => file_put_contents($file, str_repeat('notes ', 50))), 'is not a database Dockyard can read'],
    'another application\'s database' => [fn () => tap(dirname(config('dockyard.home')).'/other.sqlite', fn ($file) => (new PDO("sqlite:{$file}"))->exec('create table notes (id integer)')), 'not a Dockyard database'],
    'from a newer dockyard' => [function () {
        test()->registryDatabaseFromNewerVersion();

        return test()->registryBackup();
    }, 'comes from a newer Dockyard'],
    'missing' => [fn () => dirname(config('dockyard.home')).'/nowhere.sqlite', 'is not a file Dockyard can read'],
]);

test('starting over leaves an empty registry and removes the sites of the forgotten projects', function () {
    $this->linked('shop');
    $this->unreadableRegistryDatabase();

    $aside = app(Dockyard::class)->startRegistryFileOver();
    app(Dockyard::class)->sync();

    expect($aside)->toBeFile()
        ->and(app(Dockyard::class)->registryProblem())->toBeNull()
        ->and(Project::count())->toBe(0)
        ->and(app(Paths::class)->site('shop'))->not->toBeFile();
});

test('the files next to the unreadable database are set aside with it', function () {
    $this->unreadableRegistryDatabase();
    file_put_contents($this->home.'/dockyard.sqlite-wal', 'old wal');

    $aside = app(Dockyard::class)->startRegistryFileOver();

    expect(file_get_contents($aside.'-wal'))->toBe('old wal');
});

test('a second recovery in the same second keeps the first database set aside', function () {
    $this->freezeTime();
    $this->unreadableRegistryDatabase();
    $first = app(Dockyard::class)->startRegistryFileOver();
    $this->unreadableRegistryDatabase();

    $second = app(Dockyard::class)->startRegistryFileOver();

    expect($second)->not->toBe($first)
        ->and($first)->toBeFile();
});
