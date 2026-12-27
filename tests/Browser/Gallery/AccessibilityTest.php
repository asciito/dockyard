<?php

/*
 * The component gallery in a real browser (docs/diseno/accesibilidad.md#como-se-prueba):
 * no accessibility issues of moderate impact or worse in light and dark, with
 * every component and state on one page.
 */

it('has no accessibility issues', function (string $appearance) {
    gallery($appearance)
        ->assertSee('Galería de componentes')
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with(['light', 'dark']);
