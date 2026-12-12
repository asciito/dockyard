<?php

use App\Dockyard\Support\JsonFile;

test('a missing file reads as the default', function () {
    expect(JsonFile::read($this->projectFolder('state').'/missing.json', ['running' => false]))->toBe(['running' => false]);
});

test('written data reads back the same', function () {
    $file = $this->projectFolder('state').'/shop.json';

    JsonFile::write($file, ['label' => 'Iniciando · shop', 'path' => '/Users/jane/shop']);

    expect(JsonFile::read($file))->toBe(['label' => 'Iniciando · shop', 'path' => '/Users/jane/shop']);
});

test('writing creates the missing folders and leaves no temporary file', function () {
    $folder = $this->projectFolder('home').'/state/nested';

    JsonFile::write($folder.'/shop.json', ['running' => true]);

    expect(scandir($folder))->toBe(['.', '..', 'shop.json']);
});

test('written json is readable by people', function () {
    $file = $this->projectFolder('state').'/shop.json';

    JsonFile::write($file, ['path' => '/Users/jane/Café']);

    expect(file_get_contents($file))->toBe("{\n    \"path\": \"/Users/jane/Café\"\n}\n");
});

test('data that cannot be encoded fails without touching the file', function () {
    $file = $this->projectFolder('state', ['shop.json' => '{"running": true}']).'/shop.json';

    expect(fn () => JsonFile::write($file, ['label' => "\xB1\x31"]))->toThrow(JsonException::class);

    expect(file_get_contents($file))->toBe('{"running": true}');
});
