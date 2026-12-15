<?php

/*
 * The page header of the UI library.
 */

test('a page header holds the only h1, with its breadcrumbs, state, description and actions', function () {
    $header = renderDock(<<<'BLADE'
        <dock:page-header title="shop">
            <x-slot:breadcrumbs><p>Ruta</p></x-slot:breadcrumbs>
            <x-slot:leading><span data-test="monogram">SH</span></x-slot:leading>
            <x-slot:meta><span data-test="state">En ejecución</span></x-slot:meta>
            <x-slot:description>https://shop.localhost</x-slot:description>
            <x-slot:actions><button type="button">Reiniciar</button></x-slot:actions>
        </dock:page-header>
        BLADE)->querySelector('header');

    $h1 = $header->querySelector('h1');

    expect($header->hasAttribute('data-dock-page-header'))->toBeTrue()
        ->and($header->querySelectorAll('h1')->length)->toBe(1)
        ->and(trim($h1->textContent))->toBe('shop')
        ->and($header->firstElementChild->textContent)->toBe('Ruta')
        ->and($h1->parentElement->querySelector('[data-test="state"]'))->not->toBeNull()
        ->and($header->querySelector('[data-test="monogram"]'))->not->toBeNull()
        ->and($header->textContent)->toContain('https://shop.localhost')
        ->and($header->querySelector('button')->textContent)->toBe('Reiniciar')
        ->and($header->classList->contains('app-drag'))->toBeFalse()
        ->and($header->classList->contains('max-lg:with-sidebar:ps-12'))->toBeTrue()
        ->and($header->classList->contains('pb-4'))->toBeTrue()
        ->and($header->classList->contains('sticky'))->toBeFalse()
        ->and($header->hasAttribute('x-data'))->toBeFalse();
});

test('a sticky page header holds its tabs and marks itself once it is stuck', function () {
    $header = renderDock(<<<'BLADE'
        <dock:page-header title="shop" sticky>
            <x-slot:tabs><div role="tablist">Pestañas</div></x-slot:tabs>
        </dock:page-header>
        BLADE)->querySelector('header');

    expect($header->classList->contains('sticky'))->toBeTrue()
        ->and($header->classList->contains('top-0'))->toBeTrue()
        ->and($header->classList->contains('z-(--z-header)'))->toBeTrue()
        ->and($header->classList->contains('data-stuck:bg-canvas'))->toBeTrue()
        ->and($header->classList->contains('data-stuck:border-subtle'))->toBeTrue()
        ->and($header->classList->contains('data-stuck:shadow-xs'))->toBeTrue()
        ->and($header->classList->contains('pb-4'))->toBeFalse()
        ->and($header->getAttribute('x-data'))->toBe('dockPageHeader')
        ->and($header->getAttribute('x-bind:data-stuck'))->toBe('stuck')
        ->and($header->lastElementChild->querySelector('[role="tablist"]'))->not->toBeNull();
});
