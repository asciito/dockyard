<?php

/*
 * The text primitives of the UI library: heading, text, link and separator.
 */

use Dom\Element;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

function renderFirst(string $template, string $selector): ?Element
{
    return renderDock($template)->querySelector($selector);
}

test('a heading uses the element of its level and the size that goes with it', function (int $level, string $tag, string $size) {
    $heading = renderFirst("<dock:heading level=\"{$level}\">Proyectos</dock:heading>", $tag);

    expect($heading->textContent)->toBe('Proyectos')
        ->and($heading->classList->contains($size))->toBeTrue();
})->with([
    'level 1' => [1, 'h1', 'text-display'],
    'level 2' => [2, 'h2', 'text-title'],
    'level 3' => [3, 'h3', 'text-heading'],
    'level 4' => [4, 'h4', 'text-heading'],
]);

test('a heading keeps its level when it is drawn at another size', function () {
    $heading = renderFirst('<dock:heading level="3" size="title">Contenedores</dock:heading>', 'h3');

    expect($heading->classList->contains('text-title'))->toBeTrue()
        ->and($heading->classList->contains('text-heading'))->toBeFalse();
});

test('a heading level outside 1 to 4 fails', function () {
    expect(fn () => Blade::render('<dock:heading level="5">Título</dock:heading>'))
        ->toThrow(ViewException::class, 'Unknown heading level [5]');
});

test('text is a muted body paragraph by default', function () {
    $text = renderFirst('<dock:text>Se crea con credenciales propias.</dock:text>', 'p');

    expect($text->className)->toBe('text-body text-muted');
});

test('text tones use the ink colour of each state', function (string $tone, string $class) {
    $text = renderFirst("<dock:text tone=\"{$tone}\">Texto</dock:text>", 'p');

    expect($text->classList->contains($class))->toBeTrue();
})->with([
    'ink' => ['ink', 'text-ink'],
    'danger' => ['danger', 'text-danger-ink'],
    'success' => ['success', 'text-success-ink'],
    'warning' => ['warning', 'text-warning-ink'],
]);

test('mono text uses the inline code style in the chosen element', function () {
    $text = renderFirst('<dock:text size="small" mono as="span">~/Code/shop</dock:text>', 'span');

    expect($text->className)->toBe('font-mono text-code-inline text-muted');
});

test('a link with an address is an underlined anchor', function () {
    $link = renderFirst('<dock:link href="https://laravel.com">Laravel</dock:link>', 'a');

    expect($link->getAttribute('href'))->toBe('https://laravel.com')
        ->and($link->classList->contains('underline'))->toBeTrue();
});

test('a link without an address is a button that runs its action', function () {
    $link = renderFirst('<dock:link wire:click="openUrl" variant="subtle">Abrir</dock:link>', 'button');

    expect($link->getAttribute('type'))->toBe('button')
        ->and($link->getAttribute('wire:click'))->toBe('openUrl')
        ->and($link->classList->contains('underline'))->toBeFalse();
});

test('an inherit link keeps the colour of the text around it', function () {
    $link = renderFirst('<dock:link href="/projects/shop" variant="inherit">shop</dock:link>', 'a');

    expect($link->classList->contains('underline'))->toBeFalse()
        ->and($link->classList->contains('text-muted'))->toBeFalse()
        ->and($link->classList->contains('focus-visible:focus-ring'))->toBeTrue();
});

test('an external link says that it opens outside Dockyard', function () {
    $link = renderFirst('<dock:link href="https://shop.localhost" external>shop.localhost</dock:link>', 'a');

    expect($link->querySelector('svg')->getAttribute('aria-hidden'))->toBe('true')
        ->and($link->querySelector('.sr-only')->textContent)->toBe('(se abre fuera de Dockyard)');
});

test('a horizontal separator is a rule between sections', function () {
    $separator = renderFirst('<dock:separator class="my-6" />', 'hr');

    expect($separator->classList->contains('my-6'))->toBeTrue();
});

test('a vertical separator is decoration hidden from assistive technology', function () {
    $separator = renderFirst('<dock:separator orientation="vertical" />', 'div');

    expect($separator->getAttribute('aria-hidden'))->toBe('true');
});

test('a separator with a label shows the label between two lines', function () {
    $html = Blade::render('<dock:separator label="o" />');

    expect(strip_tags($html))->toContain('o')
        ->and(substr_count($html, 'aria-hidden="true"'))->toBe(2);
});
