<?php

use App\Dockyard\Support\FreeName;

test('a free base name is kept as it is', function () {
    expect(FreeName::first('shop', fn () => false))->toBe('shop');
});

test('a taken name gets the first free numbered suffix', function () {
    $taken = ['shop', 'shop-1', 'shop-2'];

    expect(FreeName::first('shop', fn (string $name) => in_array($name, $taken, true)))->toBe('shop-3');
});
