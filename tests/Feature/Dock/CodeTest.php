<?php

/*
 * The code block of the UI library. Highlighting runs on this machine, so
 * the blocks are highlighted in the tests too.
 */

use App\View\PathMask;
use Dom\Element;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

function renderCode(string $template, array $data = []): Element
{
    return renderDock($template, $data)->querySelector('div');
}

test('a code block names itself after its language and copies the original code', function () {
    $code = PathMask::home().'/Code/shop/compose.yml';

    $block = renderCode('<dock:code :code="$code" language="yaml" />', ['code' => $code]);

    $region = $block->querySelector('pre');
    $lineNumbers = $region->querySelectorAll('.line-number');
    $lineNumbers->item(0)->remove();

    expect($block->querySelector('span')->textContent)->toBe('YAML')
        ->and($region->getAttribute('role'))->toBe('region')
        ->and($region->getAttribute('aria-label'))->toBe('YAML')
        ->and($lineNumbers)->toHaveCount(1)
        ->and($region->querySelector('code')->classList->contains('dock-code-numbered'))->toBeTrue()
        ->and(trim($region->textContent))->toBe('~/Code/shop/compose.yml')
        ->and($block->querySelector('code')->getAttribute('data-unmasked'))->toBe($code);
});

test('a code block carries its code once when nothing was masked', function () {
    $html = Blade::render('<dock:code code="Listening on :80" />');

    expect(substr_count($html, 'Listening on :80'))->toBe(1)
        ->and($html)->not->toContain('data-unmasked');
});

test('a code block shows tabs as spaces, so the line numbers do not shift the indentation, and copies the tabs', function () {
    $code = "shop.localhost {\n\treverse_proxy shop:80 {\n\t\tlb_try_duration 5s\n\t}\n}\n";

    $block = renderCode('<dock:code :code="$code" language="caddyfile" />', ['code' => $code]);

    $region = $block->querySelector('pre');

    foreach (iterator_to_array($region->querySelectorAll('.line-number')) as $lineNumber) {
        $lineNumber->remove();
    }

    expect($region->textContent)->not->toContain("\t")
        ->toContain("\n    reverse_proxy shop:80 {\n        lb_try_duration 5s\n    }")
        ->and($block->querySelector('code')->getAttribute('data-unmasked'))->toBe($code);
});

test('a code block keeps its Alpine state when a poll brings new text', function () {
    $before = renderCode('<dock:code :code="$code" language="log" scroll-to-end />', ['code' => PathMask::home()."/shop | GET / 200\n"]);
    $after = renderCode('<dock:code :code="$code" language="log" scroll-to-end />', ['code' => PathMask::home()."/shop | GET / 200\n".PathMask::home()."/shop | GET /up 200\n"]);

    expect($after->getAttribute('x-data'))->toBe($before->getAttribute('x-data'));
});

test('a code block copies the same text it shows when the code is not valid UTF-8', function () {
    $block = renderCode('<dock:code :code="$code" language="log" />', ['code' => "web-1 |\tcaf\xE9\n"]);

    $shown = $block->querySelector('pre')->textContent;

    expect($shown)->toContain('caf?')
        ->and($block->querySelector('code')->getAttribute('data-unmasked'))->toBe("web-1 |\tcaf?\n");
});

test('a code block can take its own label', function () {
    $block = renderCode('<dock:code code="up -d" language="shell" label="Comando" />');

    expect($block->querySelector('span')->textContent)->toBe('Comando')
        ->and($block->querySelector('pre')->getAttribute('aria-label'))->toBe('Comando');
});

test('a code block announces the copy', function () {
    $block = renderCode('<dock:code code="APP_ENV=local" language="dotenv" />');

    expect($block->querySelector('[aria-live="polite"]'))->not->toBeNull()
        ->and($block->querySelector('button')->textContent)->toContain('Copiar');
});

test('a code block without copy has no button', function () {
    $block = renderCode('<dock:code code="texto" :copy="false" />');

    expect($block->querySelector('button'))->toBeNull()
        ->and($block->querySelector('span')->textContent)->toBe('Texto');
});

test('a code block can only be reached with the keyboard while it scrolls', function () {
    $region = renderCode('<dock:code code="texto" />')->querySelector('pre');

    expect($region->hasAttribute('tabindex'))->toBeFalse()
        ->and($region->getAttribute('x-bind:tabindex'))->toBe('scrollable ? 0 : null');
});

test('a code block limits its height to a named size', function () {
    $block = renderCode('<dock:code code="línea" language="log" max-height="lg" scroll-to-end />');

    expect($block->querySelector('pre')->classList->contains('max-h-120'))->toBeTrue()
        ->and($block->getAttribute('x-data'))->toContain('scrollToEnd: true');
});

test('a code block fails with a language or height it does not have', function (string $attributes, string $message) {
    expect(fn () => Blade::render("<dock:code code=\"x\" {$attributes} />"))
        ->toThrow(ViewException::class, $message);
})->with([
    'language' => ['language="php"', 'Unknown code language [php]'],
    'height' => ['max-height="max-h-80"', 'Unknown code max height [max-h-80]'],
]);

test('a log tells screen readers it is in English, and only a log', function (string $language, ?string $lang) {
    $block = renderCode('<dock:code code="web-1 | Listening on :80" :language="$language" />', ['language' => $language]);

    expect($block->querySelector('code')->getAttribute('lang'))->toBe($lang);
})->with([
    'log' => ['log', 'en'],
    'yaml' => ['yaml', null],
    'text' => ['text', null],
]);
