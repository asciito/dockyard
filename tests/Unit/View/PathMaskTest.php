<?php

use App\View\PathMask;

afterEach(function () {
    PathMask::useHome(null);
});

test('the home folder is masked in displayed paths', function () {
    PathMask::useHome('/Users/jane');

    expect(PathMask::mask('/Users/jane/Code/shop'))->toBe('~/Code/shop');
    expect(PathMask::mask('# Path: /Users/jane/Code/shop and /Users/jane'))->toBe('# Path: ~/Code/shop and ~');
    expect(PathMask::mask('/Users/janet/Code'))->toBe('/Users/janet/Code');
});
