<?php

use App\Dockyard\Support\AppKey;

/*
 * Every installation has its own encryption key.
 */

test('the first run creates a key that only the user can read', function () {
    $home = $this->projectFolder('installation').'/.dockyard';

    $key = AppKey::load($home.'/app.key');

    expect(AppKey::isValid($key))->toBeTrue();
    expect(fileperms($home.'/app.key') & 0777)->toBe(0600);
    expect(fileperms($home) & 0777)->toBe(0700);
    expect(glob($home.'/*.tmp'))->toBe([]);
});

test('later runs read the same key', function () {
    $file = $this->projectFolder('installation').'/app.key';

    expect(AppKey::load($file))->toBe(AppKey::load($file));
});

test('two installations get different keys', function () {
    $first = AppKey::load($this->projectFolder('first').'/app.key');
    $second = AppKey::load($this->projectFolder('second').'/app.key');

    expect($first)->not->toBe($second);
});

test('a key created by another process first is kept', function () {
    $existing = 'base64:'.base64_encode(str_repeat('k', 32));
    $file = $this->projectFolder('installation', ['app.key' => $existing."\n"]).'/app.key';

    expect(AppKey::load($file))->toBe($existing);
});

test('a file that does not hold a valid key is refused, not replaced', function (string $contents) {
    $file = $this->projectFolder('installation', ['app.key' => $contents]).'/app.key';

    expect(fn () => AppKey::load($file))->toThrow(RuntimeException::class, 'does not hold a valid app key');
    expect(file_get_contents($file))->toBe($contents);
})->with([
    'empty' => '',
    'not base64' => 'base64:not a key',
    'too short' => 'base64:'.base64_encode('short'),
    'without the prefix' => base64_encode(str_repeat('k', 32)),
]);
