<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Warnings;
use Illuminate\Support\Facades\Log;
use Tests\Support\RacedSetAside;

/*
 * A damaged file used to read as empty, and the next save replaced it with
 * the defaults. It is now set aside, logged and reported.
 */

test('a damaged file is set aside and reads as the default', function (string $contents) {
    $folder = $this->projectFolder('state', ['broken.json' => $contents]);
    $log = Log::spy();

    expect(JsonFile::read($folder.'/broken.json', ['running' => false]))->toBe(['running' => false]);

    expect(file_get_contents($folder.'/broken.json.damaged'))->toBe($contents)
        ->and($folder.'/broken.json')->not->toBeFile()
        ->and(inEnglish(app(Warnings::class)->pull()))->toBe(["[{$folder}/broken.json] could not be read, so Dockyard used the defaults. It was kept as [{$folder}/broken.json.damaged]."]);
    $log->shouldHaveReceived('warning')->once();
})->with([
    'invalid json' => '{"running": tru',
    'a scalar' => '"running"',
    'empty' => '',
]);

test('saving the settings never overwrites a damaged settings file', function () {
    $paths = app(Paths::class);
    $paths->ensure();
    $config = $paths->config();
    file_put_contents($config, '{"http_port": 8080,');

    app(Dockyard::class)->updateSettings(['https_port' => 8443]);

    expect(file_get_contents($config.'.damaged'))->toBe('{"http_port": 8080,')
        ->and(json_decode((string) file_get_contents($config), true))->toMatchArray(['https_port' => 8443]);
});

test('a file damaged again does not overwrite the one set aside before', function () {
    $folder = $this->projectFolder('state', ['broken.json' => '{"first": tru']);

    JsonFile::read($folder.'/broken.json');
    file_put_contents($folder.'/broken.json', '{"second": tru');
    JsonFile::read($folder.'/broken.json');

    expect(file_get_contents($folder.'/broken.json.damaged'))->toBe('{"first": tru')
        ->and(file_get_contents($folder.'/broken.json.damaged-2'))->toBe('{"second": tru')
        ->and(inEnglish(app(Warnings::class)->pull()))->toContain("[{$folder}/broken.json] could not be read, so Dockyard used the defaults. It was kept as [{$folder}/broken.json.damaged-2].");
});

test('a name another process takes between the check and the rename is not overwritten', function () {
    RacedSetAside::$files = [
        'raced://state/shop.json' => '{"mine": tru',
        'raced://state/shop.json.damaged' => '{"theirs": tru',
    ];
    stream_wrapper_register('raced', RacedSetAside::class);

    try {
        $data = JsonFile::read('raced://state/shop.json', ['running' => false]);
    } finally {
        stream_wrapper_unregister('raced');
    }

    expect($data)->toBe(['running' => false])
        ->and(RacedSetAside::$files)->toBe([
            'raced://state/shop.json.damaged' => '{"theirs": tru',
            'raced://state/shop.json.damaged-2' => '{"mine": tru',
        ]);
});

test('a damaged file is left in place and logged when every name is taken', function () {
    $folder = $this->projectFolder('state', ['broken.json' => '{"running": tru']);
    file_put_contents($folder.'/broken.json.damaged', 'earlier');

    foreach (range(2, 100) as $n) {
        file_put_contents("{$folder}/broken.json.damaged-{$n}", 'earlier');
    }

    $log = Log::spy();

    expect(JsonFile::read($folder.'/broken.json', ['running' => false]))->toBe(['running' => false])
        ->and(file_get_contents($folder.'/broken.json'))->toBe('{"running": tru')
        ->and($folder.'/broken.json.damaged-101')->not->toBeFile()
        ->and(app(Warnings::class)->pull())->toBe([]);
    $log->shouldHaveReceived('warning')->once()->with('Could not set aside a damaged JSON file: no free name from .damaged to .damaged-100 could be claimed.', ['path' => $folder.'/broken.json']);
});
