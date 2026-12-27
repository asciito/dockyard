<?php

/*
 * The data table of the UI library: table, table.columns, table.column,
 * table.rows, table.row and table.cell.
 */

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

test('a table is a native table named by a hidden caption, with column headers', function () {
    $document = renderDock(<<<'BLADE'
        <dock:table label="Contenedores" class="mt-4" wire:key="containers">
            <dock:table.columns>
                <dock:table.column>Servicio</dock:table.column>
                <dock:table.column align="end">Puertos</dock:table.column>
            </dock:table.columns>
            <dock:table.rows>
                <dock:table.row wire:key="web">
                    <dock:table.cell variant="strong">web</dock:table.cell>
                    <dock:table.cell align="end">8080</dock:table.cell>
                </dock:table.row>
            </dock:table.rows>
        </dock:table>
        BLADE);

    $table = $document->querySelector('table');
    $caption = $table->querySelector('caption');
    $headers = $table->querySelectorAll('thead th');

    expect(trim($caption->textContent))->toBe('Contenedores')
        ->and($caption->classList->contains('sr-only'))->toBeTrue()
        ->and($table->getAttribute('wire:key'))->toBe('containers')
        ->and($table->parentElement->classList->contains('mt-4'))->toBeTrue()
        ->and($headers->length)->toBe(2)
        ->and($headers->item(0)->getAttribute('scope'))->toBe('col')
        ->and($table->querySelector('tbody tr')->getAttribute('wire:key'))->toBe('web')
        ->and($table->querySelectorAll('td')->length)->toBe(2);
});

test('a table wrapper becomes a named, focusable region only while the table scrolls', function () {
    $wrapper = renderDock('<dock:table label="Puertos"><dock:table.rows /></dock:table>')
        ->querySelector('table')
        ->parentElement;

    expect($wrapper->getAttribute('x-data'))->toBe('dockTableScroll')
        ->and($wrapper->hasAttribute('tabindex'))->toBeFalse()
        ->and($wrapper->hasAttribute('role'))->toBeFalse()
        ->and($wrapper->getAttribute('x-bind:tabindex'))->toBe('scrolls ? 0 : null')
        ->and($wrapper->getAttribute('x-bind:role'))->toBe("scrolls ? 'region' : null")
        ->and($wrapper->getAttribute('x-bind:aria-label'))->toBe("scrolls ? 'Puertos' : null");
});

test('a table part with an unknown alignment or variant fails', function (string $template, string $message) {
    expect(fn () => Blade::render($template))->toThrow(ViewException::class, $message);
})->with([
    'column alignment' => ['<dock:table.column align="center">A</dock:table.column>', 'Unknown table column alignment [center]'],
    'cell alignment' => ['<dock:table.cell align="center">A</dock:table.cell>', 'Unknown table cell alignment [center]'],
    'cell variant' => ['<dock:table.cell variant="muted">A</dock:table.cell>', 'Unknown table cell variant [muted]'],
]);
