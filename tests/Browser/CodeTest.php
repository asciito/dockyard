<?php

/*
 * The code block in a real browser: copying reads the text the block shows,
 * so the page does not carry the code twice.
 */

use App\Livewire\Gallery;

it('copies the code a block shows, without its line numbers', function (string $label, string $method) {
    $copied = visit(route('gallery'))->script(<<<JS
        Alpine.\$data(document.querySelector('pre[aria-label="{$label}"]').closest('[x-data]')).text()
        JS);

    expect($copied)->toBe(rtrim((new Gallery)->{$method}(), "\n"));
})->with([
    'numbered YAML' => ['YAML', 'composeExample'],
    'log' => ['Registro de shop', 'logExample'],
]);

it('does not claim a copy the clipboard refused', function () {
    $copied = visit(route('gallery'))->script(<<<'JS'
        (async () => {
            navigator.clipboard.writeText = () => Promise.reject(new DOMException('Denied', 'NotAllowedError'));
            const button = document.querySelector('pre[aria-label="YAML"]').closest('[x-data]').querySelector('[x-data="dockCopy"]');
            const copy = Alpine.$data(button);

            await copy.copy('compose.yml');

            return copy.copied;
        })()
        JS);

    expect($copied)->toBeFalse();
});
