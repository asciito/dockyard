<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\ColimaBinary;

beforeEach(function () {
    $this->originalPath = getenv('PATH');
});

afterEach(function () {
    putenv('PATH='.$this->originalPath);
});

test('the colima of the first search path that has one is used', function () {
    $empty = $this->projectFolder('empty');
    $plain = $this->projectFolder('plain', ['colima' => '']);
    $first = $this->projectFolder('first', ['colima' => "#!/bin/sh\n"]);
    $second = $this->projectFolder('second', ['colima' => "#!/bin/sh\n"]);
    chmod("{$first}/colima", 0755);
    chmod("{$second}/colima", 0755);

    $colima = new ColimaBinary(configured: null, searchPaths: [$empty, $plain, $first.'/', $second]);

    expect($colima->path())->toBe("{$first}/colima");
});

test('the configured colima wins without searching', function () {
    $colima = new ColimaBinary(configured: '/configured/colima', searchPaths: [$this->projectFolder('empty')]);

    expect($colima->path())->toBe('/configured/colima');
});

test('the PATH is not searched for colima', function () {
    $inPath = $this->projectFolder('path', ['colima' => "#!/bin/sh\n"]);
    chmod("{$inPath}/colima", 0755);
    putenv("PATH={$inPath}");

    $colima = new ColimaBinary(configured: null, searchPaths: [$this->projectFolder('search')]);

    expect(fn () => $colima->path())->toThrow(DockyardException::class, 'Colima is not installed.');
});
