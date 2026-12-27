<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Support\Paths;
use Tests\Support\RacedFolders;

/*
 * The app, the supervisor and the CLI can all start at once and create the
 * same folders.
 */

test('a folder that appears while the home is being created is not an error', function () {
    RacedFolders::reset();
    stream_wrapper_register('raced', RacedFolders::class);

    try {
        (new Paths('raced://dockyard'))->ensure();
    } finally {
        stream_wrapper_unregister('raced');
    }

    expect(RacedFolders::$created)->toContain('raced://dockyard');
});

test('a folder that cannot be created still fails and says why', function () {
    $file = tempnam(sys_get_temp_dir(), 'dockyard-in-the-way');

    try {
        expect(fn () => (new Paths("{$file}/dockyard"))->ensure())
            ->toThrow(RuntimeException::class, "Cannot create the folder {$file}/dockyard: mkdir():");
    } finally {
        unlink($file);
    }
});

test('the folder of the app log tolerates the same race', function () {
    RacedFolders::reset();
    stream_wrapper_register('raced', RacedFolders::class);
    app()->useStoragePath('raced://storage');

    try {
        $folder = app(Dockyard::class)->appLogs();
    } finally {
        stream_wrapper_unregister('raced');
    }

    expect($folder)->toBe('raced://storage/logs');
});

test('a folder created by someone else is accepted by the shared helper', function () {
    RacedFolders::reset();
    stream_wrapper_register('raced', RacedFolders::class);

    try {
        Paths::createFolder('raced://throwaway', 0700);
    } finally {
        stream_wrapper_unregister('raced');
    }

    expect(RacedFolders::$created)->toContain('raced://throwaway');
});
