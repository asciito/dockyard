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

// The accessibility check misses it: with the text and the background the same colour, it asks for review instead of failing.
it('keeps the accent the same in light and dark', function () {
    $accent = 'getComputedStyle(document.documentElement).getPropertyValue("--color-accent")';

    $light = gallery('light')->script($accent);
    $dark = gallery('dark')->script($accent);

    expect($dark)->toBe($light)->not->toBe('#fff');
});
