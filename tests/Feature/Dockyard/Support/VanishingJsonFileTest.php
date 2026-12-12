<?php

use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Warnings;
use Tests\Support\UnreadableFiles;
use Tests\Support\VanishingFiles;

/*
 * The app, the supervisor and the CLI share the state files, and any of them
 * can delete one while another is reading it.
 */

test('a file that vanishes while it is being read reads as missing', function () {
    VanishingFiles::reset();
    stream_wrapper_register('vanishing', VanishingFiles::class);

    try {
        $data = JsonFile::read('vanishing://state/shop.json', ['running' => false]);
    } finally {
        stream_wrapper_unregister('vanishing');
    }

    expect($data)->toBe(['running' => false])
        ->and(VanishingFiles::$opened)->toBe(['vanishing://state/shop.json'])
        ->and(app(Warnings::class)->pull())->toBe([]);
});

test('a file that is there but cannot be read fails and says which', function () {
    stream_wrapper_register('unreadable', UnreadableFiles::class);

    try {
        expect(fn () => JsonFile::read('unreadable://state/shop.json', ['running' => false]))
            ->toThrow(RuntimeException::class, 'Could not read [unreadable://state/shop.json].');
    } finally {
        stream_wrapper_unregister('unreadable');
    }
});
