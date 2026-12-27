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

test('a heading uses the element of its level', function (int $level, string $tag) {
    $heading = renderFirst("<dock:heading level=\"{$level}\">Proyectos</dock:heading>", $tag);

    expect($heading->textContent)->toBe('Proyectos');
})->with([
    'level 1' => [1, 'h1'],
    'level 2' => [2, 'h2'],
    'level 3' => [3, 'h3'],
    'level 4' => [4, 'h4'],
]);

test('a heading keeps its level when it is drawn at another size', function () {
    $heading = renderFirst('<dock:heading level="3" size="title">Contenedores</dock:heading>', 'h3');

    expect($heading->textContent)->toBe('Contenedores');
});

test('a heading level outside 1 to 4 fails', function () {
    expect(fn () => Blade::render('<dock:heading level="5">Título</dock:heading>'))
        ->toThrow(ViewException::class, 'Unknown heading level [5]');
});

test('text is a paragraph by default and the element it is given otherwise', function (string $template, string $tag, string $content) {
    expect(renderFirst($template, $tag)->textContent)->toBe($content);
})->with([
    'default' => ['<dock:text>Se crea con credenciales propias.</dock:text>', 'p', 'Se crea con credenciales propias.'],
    'as a span' => ['<dock:text size="small" mono as="span">~/Code/shop</dock:text>', 'span', '~/Code/shop'],
]);

test('a link with an address is an anchor', function () {
    $link = renderFirst('<dock:link href="https://laravel.com">Laravel</dock:link>', 'a');

    expect($link->getAttribute('href'))->toBe('https://laravel.com');
});

test('a link without an address is a button that runs its action', function () {
    $link = renderFirst('<dock:link wire:click="openUrl" variant="subtle">Abrir</dock:link>', 'button');

    expect($link->getAttribute('type'))->toBe('button')
        ->and($link->getAttribute('wire:click'))->toBe('openUrl');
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
