<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Paths;

/*
 * The Dockyard home is private to the user and is never guessed.
 */

beforeEach(fn () => $this->fakeDocker(results: $this->operationLaunches()));

test('the dockyard home defaults to a folder in the user home', function () {
    config(['dockyard.home' => null]);

    expect(HomeDirectory::dockyard())->toBe(HomeDirectory::user().'/.dockyard');
});

test('DOCKYARD_HOME replaces the default', function () {
    config(['dockyard.home' => '/srv/dockyard/']);

    expect(HomeDirectory::dockyard())->toBe('/srv/dockyard');
});

test('a relative DOCKYARD_HOME is refused', function () {
    config(['dockyard.home' => 'dockyard']);

    expect(fn () => HomeDirectory::dockyard())->toThrow(RuntimeException::class, 'must be an absolute path');
});

test('the folders of the dockyard home are private to the user', function () {
    $paths = app(Paths::class);

    $paths->ensure();

    foreach ([$paths->home(), $paths->appliedSites(), $paths->caRoot(), $paths->logs(), $paths->state()] as $folder) {
        expect(fileperms($folder) & 0777)->toBe(0700, $folder);
    }
});

test('state files are written readable by the user only', function () {
    $paths = app(Paths::class);

    $this->linked('shop');
    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', '--', 'shop']);

    foreach ([$paths->override('shop'), $paths->site('shop'), $paths->log('project.shop'), $paths->operation('project.shop')] as $file) {
        expect(fileperms($file) & 0777)->toBe(0600, $file);
    }
});

test('the shell profile stays readable by the users of the containers', function () {
    $paths = app(Paths::class);

    $this->linked('shop', compose: $this->mountedCompose(), files: ['artisan' => '']);

    expect(fileperms($paths->shellProfile()) & 0777)->toBe(0644);
});

test('the log of a detached command is readable by the user only', function () {
    $log = app(Paths::class)->log('watchdog');

    app(Operations::class)->detach($log, ['true']);

    expect(fileperms($log) & 0777)->toBe(0600);
});
