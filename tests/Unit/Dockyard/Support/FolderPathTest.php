<?php

use App\Dockyard\Support\FolderPath;

test('a folder is written as it is on a disk that ignores case', function () {
    $path = $this->projectFolder('Shop/Src');

    expect(FolderPath::normalize(strtolower($path)))->toBe($path);
})->skip(fn () => ! is_dir(strtoupper(sys_get_temp_dir())), 'the temporary folder is on a disk that tells case apart');

test('a symbolic link and a trailing slash give the folder they point at', function () {
    $path = $this->projectFolder('shop');
    symlink($path, dirname($path).'/link');

    expect(FolderPath::normalize(dirname($path).'/link/'))->toBe($path);
});

test('a folder that does not exist keeps its path without the trailing slash', function () {
    expect(FolderPath::normalize('/projects/Missing/'))->toBe('/projects/Missing');
});

test('a folder comes with each folder above it, the deepest first', function () {
    expect(FolderPath::withParents('/Users/jane/shop'))->toBe(['/Users/jane/shop', '/Users/jane', '/Users']);
});
