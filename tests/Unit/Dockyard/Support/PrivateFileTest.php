<?php

use App\Dockyard\Support\PrivateFile;

/*
 * State files are private from the moment they are written, without changing
 * the umask of the process (the programs Dockyard starts, like the user's
 * editor, inherit it).
 */

test('a new file and its missing folders are readable by the user only', function () {
    $file = $this->projectFolder('home').'/state/nested/shop.json';

    expect(PrivateFile::put($file, '{}'))->toBeTrue();

    expect(fileperms($file) & 0777)->toBe(0600);
    expect(fileperms(dirname($file)) & 0777)->toBe(0700);
    expect(file_get_contents($file))->toBe('{}');
});

test('the umask of the process is left as it was', function () {
    $umask = umask(0022);

    try {
        PrivateFile::put($this->projectFolder('home').'/shop.json', '{}');

        expect(umask())->toBe(0022);
    } finally {
        umask($umask);
    }
});

test('a file that already exists keeps its permissions', function () {
    $file = $this->projectFolder('home', ['laravel.sh' => 'old']).'/laravel.sh';
    chmod($file, 0644);

    PrivateFile::put($file, 'new');

    clearstatcache();
    expect(fileperms($file) & 0777)->toBe(0644);
});

test('an empty file is created readable by the user only, with its missing folders', function () {
    $file = $this->projectFolder('home').'/nested/dockyard.sqlite';

    PrivateFile::create($file);

    expect(fileperms($file) & 0777)->toBe(0600)
        ->and(fileperms(dirname($file)) & 0777)->toBe(0700)
        ->and(file_get_contents($file))->toBe('');
});

test('creating a file that already exists leaves its contents alone', function () {
    $file = $this->projectFolder('home', ['dockyard.sqlite' => 'data']).'/dockyard.sqlite';

    PrivateFile::create($file);

    expect(file_get_contents($file))->toBe('data');
});

test('a replacement that cannot be moved into place fails and leaves no temporary file', function () {
    $folder = $this->projectFolder('home');
    mkdir($folder.'/shop.json');

    expect(fn () => PrivateFile::replace($folder.'/shop.json', '{}'))->toThrow(RuntimeException::class, 'Could not write');

    expect(scandir($folder))->toBe(['.', '..', 'shop.json']);
});
