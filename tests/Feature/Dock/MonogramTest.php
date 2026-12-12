<?php

/*
 * The monogram of a framework or an add-on on its brand colour.
 */

use Dom\Element;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

function renderMonogram(string $template): Element
{
    return renderDock($template)->querySelector('div');
}

test('a monogram is an image named after its framework', function () {
    $monogram = renderMonogram('<dock:monogram color="#336791" initials="Pg" label="PostgreSQL" />');

    expect(trim($monogram->textContent))->toBe('Pg')
        ->and($monogram->getAttribute('role'))->toBe('img')
        ->and($monogram->getAttribute('aria-label'))->toBe('PostgreSQL');
});

test('a monogram paints the colours that keep its initials readable', function () {
    $monogram = renderMonogram('<dock:monogram color="#ff2d20" initials="La" label="Laravel" size="lg" />');

    expect($monogram->getAttribute('style'))->toBe('background-color: #ec0501; color: #ffffff;');
});

test('a neutral monogram is grey and needs no brand colour', function () {
    $monogram = renderMonogram('<dock:monogram neutral initials="Sh" label="shop" />');

    expect($monogram->getAttribute('style'))->toContain('background-color: #71717a;');
});

test('a monogram next to its written name is hidden from assistive technology', function () {
    $monogram = renderMonogram('<dock:monogram color="#00758f" initials="My" label="MySQL" size="sm" decorative />');

    expect($monogram->getAttribute('aria-hidden'))->toBe('true')
        ->and($monogram->hasAttribute('role'))->toBeFalse();
});

test('a monogram fails with a size or initials it does not have', function (string $attributes, string $message) {
    expect(fn () => Blade::render("<dock:monogram color=\"#336791\" label=\"PostgreSQL\" {$attributes} />"))
        ->toThrow(ViewException::class, $message);
})->with([
    'size' => ['initials="Pg" size="xl"', 'Unknown monogram size [xl]'],
    'initials' => ['initials="Post"', 'A monogram shows one to three letters, not [Post]'],
]);
