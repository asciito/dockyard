<?php

/*
 * The overlays of the component gallery in a real browser
 * (docs/diseno/accesibilidad.md#como-se-prueba): no accessibility issues of
 * moderate impact or worse in light and dark with a modal, a flyout and the
 * toasts on screen.
 */

it('has no accessibility issues with a modal open', function (string $appearance) {
    $page = gallery($appearance)->click('Abrir diálogo')->assertVisible('dialog[open]');

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with(['light', 'dark']);

it('has no accessibility issues with a flyout open', function (string $appearance) {
    $page = gallery($appearance)->click('Abrir panel lateral')->assertVisible('dialog[open]');

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with(['light', 'dark']);

it('has no accessibility issues with toasts shown', function (string $appearance) {
    $page = gallery($appearance)
        ->click('Aviso success')
        ->click('Aviso warning')
        ->click('Aviso danger')
        ->assertSee('No se pudo iniciar shop.');

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with(['light', 'dark']);
