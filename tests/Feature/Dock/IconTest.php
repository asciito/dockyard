<?php

use Dom\Element;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

/**
 * @param  array<string, mixed>  $data
 */
function renderIcon(string $template, array $data = []): Element
{
    return renderDock($template, $data)->querySelector('svg');
}

test('an icon without a label is decorative and hidden from assistive technology', function () {
    $icon = renderIcon('<dock:icon name="play" />');

    expect($icon->getAttribute('aria-hidden'))->toBe('true')
        ->and($icon->hasAttribute('role'))->toBeFalse()
        ->and($icon->hasAttribute('aria-label'))->toBeFalse()
        ->and($icon->classList->contains('size-icon-micro'))->toBeTrue();
});

test('an icon with a label is an image with that accessible name', function () {
    $icon = renderIcon('<dock:icon name="exclamation-triangle" :label="$label" />', ['label' => 'Aviso "importante" <b>ya</b>']);

    expect($icon->getAttribute('role'))->toBe('img')
        ->and($icon->getAttribute('aria-label'))->toBe('Aviso "importante" <b>ya</b>')
        ->and($icon->hasAttribute('aria-hidden'))->toBeFalse();
});

test('each variant draws the heroicon of its size', function (string $variant, string $viewBox, string $size) {
    $icon = renderIcon("<dock:icon name=\"play\" variant=\"{$variant}\" class=\"ms-1\" />");

    expect($icon->getAttribute('viewBox'))->toBe($viewBox)
        ->and($icon->classList->contains($size))->toBeTrue()
        ->and($icon->classList->contains('ms-1'))->toBeTrue();
})->with([
    'micro' => ['micro', '0 0 16 16', 'size-icon-micro'],
    'mini' => ['mini', '0 0 20 20', 'size-icon-sm'],
    'outline' => ['outline', '0 0 24 24', 'size-icon-md'],
]);

test('the icon takes the colour of the text', function (string $variant, string $attribute) {
    $icon = renderIcon("<dock:icon name=\"play\" variant=\"{$variant}\" />");

    expect($icon->getAttribute($attribute))->toBe('currentColor');
})->with([
    'solid' => ['micro', 'fill'],
    'outline' => ['outline', 'stroke'],
]);

test('the loading icon spins unless the system asks to reduce motion', function () {
    $icon = renderIcon('<dock:icon name="loading" />');

    expect($icon->classList->contains('animate-spin'))->toBeTrue()
        ->and($icon->classList->contains('motion-reduce:animate-none'))->toBeTrue();
});

test('an icon that is not in the local set fails with the name to add', function () {
    expect(fn () => Blade::render('<dock:icon name="rocket-launch" />'))
        ->toThrow(ViewException::class, 'Unknown icon [rocket-launch]');
});

test('an icon name cannot reach files outside the icon set', function () {
    expect(fn () => Blade::render('<dock:icon name="../../../.env" />'))
        ->toThrow(ViewException::class, 'Invalid icon name');
});

test('an icon name cannot end in a line break', function () {
    expect(fn () => Blade::render('<dock:icon :name="$name" />', ['name' => "check\n"]))
        ->toThrow(ViewException::class, 'Invalid icon name');
});

test('every icon in the local set has its three variants', function () {
    $names = fn (string $variant): array => array_map(
        fn (string $path): string => basename($path, '.svg'),
        glob(resource_path("icons/heroicons/{$variant}/*.svg")),
    );

    expect($names('micro'))->not->toBeEmpty()
        ->and($names('mini'))->toBe($names('micro'))
        ->and($names('outline'))->toBe($names('micro'));
});
