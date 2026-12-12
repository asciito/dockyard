<?php

/*
 * The colours of a monogram on a brand colour: white text first, ink on a
 * light colour, and a darker background when neither works.
 */

use App\View\BrandColor;

test('a brand colour that white text reaches keeps its colour and gets white text', function () {
    $colours = BrandColor::fromHex('#336791');

    expect($colours->background)->toBe('#336791')
        ->and($colours->foreground)->toBe('#ffffff');
});

test('a light brand colour that white text does not reach gets the ink of the light theme', function () {
    $colours = BrandColor::fromHex('#00DC82');

    expect($colours->background)->toBe('#00dc82')
        ->and($colours->foreground)->toBe('oklch(0.21 0.006 285.885)');
});

test('a darker brand colour that white text does not reach is darkened just enough for white text', function () {
    // #ff2d20 with white text is 3.7:1; #ec0501 is 4.58:1.
    $colours = BrandColor::fromHex('#ff2d20');

    expect($colours->background)->toBe('#ec0501')
        ->and($colours->foreground)->toBe('#ffffff');
});

test('a brand colour that is not #rrggbb fails', function (string $colour) {
    expect(fn () => BrandColor::fromHex($colour))->toThrow(InvalidArgumentException::class, "Invalid brand colour [{$colour}]");
})->with(['#fff', 'red', 'ff2d20', 'a trailing line break' => "#ff2d20\n"]);
