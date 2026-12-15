<?php

/*
 * The component gallery in a real browser (docs/diseno/accesibilidad.md#como-se-prueba):
 * no accessibility issues of moderate impact or worse in light and dark, with
 * the overlays closed and open, and the keyboard patterns that have their own
 * logic: modal, tabs, radio group and the menu bar panel.
 */

use App\View\Toast;

function gallery(string $appearance): mixed
{
    $page = visit(route('gallery'));

    return $appearance === 'dark' ? $page->inDarkMode() : $page;
}

/**
 * A JavaScript expression that is true once the focused element has the given text.
 */
function focusedText(string $text): string
{
    return 'document.activeElement?.textContent.trim() === '.json_encode($text);
}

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

it('replaces a toast that carries the same key, in its place', function () {
    $page = gallery('light');

    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'info', text: 'Primera versión', key: 'sync' })");
    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'success', text: 'Otro aviso' })");
    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'danger', text: 'Segunda versión', key: 'sync' })");

    $page->assertSee('Segunda versión')
        ->assertDontSee('Primera versión')
        ->assertScript('Array.from(document.querySelectorAll("[data-dock-toasts] [x-show=\'toast.visible\']")).filter((toast) => toast.style.display !== "none").map((toast) => toast.textContent.trim().split(/\s+/).slice(0, 2).join(" "))', ['Segunda versión', 'Otro aviso'])
        ->assertNoJavaScriptErrors();
});

it('shows a replaced toast above a modal opened after it', function () {
    $page = gallery('light');

    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'info', text: 'Primera versión', key: 'sync' })");
    $page->assertSee('Primera versión')
        ->click('Abrir diálogo')
        ->assertVisible('dialog[open]');

    // The top layer stacks in the order things are shown, and the modal makes the page inert to hit
    // testing, so what can be seen is the stack being shown again after the modal.
    $page->script('window.toastsShownAboveModal = false; document.querySelector("[data-dock-toasts]").addEventListener("beforetoggle", (event) => { window.toastsShownAboveModal ||= event.newState === "open" && document.querySelector("dialog[open]") !== null; })');
    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'danger', text: 'Segunda versión', key: 'sync' })");

    $page->assertSee('Segunda versión')
        ->assertScript('window.toastsShownAboveModal', true)
        ->assertNoJavaScriptErrors();
});

it('moves the focus into a modal, closes it with Escape and gives the focus back', function () {
    $page = gallery('light')->click('Abrir diálogo');

    $page->assertVisible('dialog[open]')
        ->assertScript('document.activeElement === document.querySelector("dialog[open] input")', true);

    $page->keys('dialog[open] input', 'Escape')
        ->assertNotPresent('dialog[open]')
        ->assertScript(focusedText('Abrir diálogo'), true);
});

it('starts a confirmation on Cancel, never on the action', function () {
    gallery('light')
        ->click('Eliminar shop')
        ->assertVisible('dialog[open]')
        ->assertScript(focusedText('Cancelar'), true);
});

it('moves between tabs with the arrow keys, Home and End', function () {
    $page = gallery('light');
    $selected = 'document.querySelector("[aria-label=\'Detalle del proyecto\'] [aria-selected=true]")?.textContent.trim()';

    $page->keys('[role=tab]:has-text("General")', 'ArrowRight')
        ->assertScript($selected, 'Compose')
        ->assertScript(focusedText('Compose'), true)
        ->assertSee('Panel de Compose.');

    $page->keys('[role=tab]:has-text("Compose")', 'End')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("Actividad")', true);

    $page->keys('[role=tab]:has-text("Actividad")', 'Home')
        ->assertScript($selected, 'General')
        ->assertSee('Panel general.');
});

it('chooses an option of a radio group with the arrow keys', function () {
    $page = gallery('light');
    $checked = 'document.querySelector("input[value=list]").checked';

    $page->assertScript($checked, false)
        ->keys('input[value=grid]', 'ArrowRight')
        ->assertScript($checked, true);
});

it('moves through the menu bar panel with the arrow keys', function () {
    $page = gallery('light');

    $page->keys('[data-test=menu-shop]', 'ArrowDown')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("blog")', true);

    // The failed row is disabled: ↓ skips it.
    $page->keys('[data-dock-menu-item]:focus', 'ArrowDown')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("Ajustes")', true);

    $page->keys('[data-dock-menu-item]:focus', 'Home')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("shop")', true);

    $page->keys('[data-dock-menu-item]:focus', 'ArrowRight')
        ->assertScript('document.activeElement?.getAttribute("aria-label")', 'Detener shop');

    $page->keys('[aria-label="Detener shop"]', 'ArrowLeft')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("shop")', true);
});

it('keeps the selected tab when its tabs appear with the flyout', function () {
    gallery('light')
        ->click('Abrir panel lateral')
        ->assertVisible('dialog[open]')
        ->assertSee('Elige el tipo.')
        ->assertNoJavaScriptErrors()
        ->assertScript('document.querySelector("dialog[open] [aria-selected=true]")?.textContent.trim()', 'Tipo')
        ->click('Versión')
        ->assertSee('Elige su versión.')
        ->assertNoJavaScriptErrors();
});

/**
 * A JavaScript expression with the computed `app-region` of the first element that matches the selector.
 */
function appRegion(string $selector): string
{
    return 'getComputedStyle(document.querySelector('.json_encode($selector).')).getPropertyValue("app-region")';
}

// Electron keeps a drag zone where it was until the window lays out again: one that moves with
// the page would end up over the controls that scroll under it, and swallow their clicks.
it('drags the window only by the window bar, never by the page header that scrolls', function () {
    gallery('light')
        ->assertScript(appRegion('[data-dock-titlebar]'), 'drag')
        ->assertScript(appRegion('[data-dock-page-header]').' === "drag"', false);
});

// A modal sits in the top layer, over the window bar, but Electron still draws the drag zone
// under it: the controls of the modal that fall on the bar would not take the clicks.
it('stops dragging by the window bar while a modal is open', function (string $trigger) {
    gallery('light')
        ->click($trigger)
        ->assertVisible('dialog[open]')
        ->assertScript(appRegion('[data-dock-titlebar]'), 'no-drag')
        ->click('dialog[open] [data-dock-modal-close]')
        ->assertNotPresent('dialog[open]')
        ->assertScript(appRegion('[data-dock-titlebar]'), 'drag');
})->with(['Abrir diálogo', 'Abrir panel lateral']);

it('keeps the page behind an open modal still, and where it was once the modal closes', function (string $trigger) {
    $page = gallery('light')->assertScript('getComputedStyle(document.documentElement).overflowY', 'visible');

    // Clicking scrolls the trigger into view first: the place to keep is where the page is with the modal open.
    $page->click($trigger)
        ->assertVisible('dialog[open]')
        ->assertScript('getComputedStyle(document.documentElement).overflowY', 'hidden')
        ->assertScript('getComputedStyle(document.querySelector("dialog[open]")).overscrollBehaviorY', 'contain');

    $scrolled = $page->script('window.scrollY');

    $page->click('dialog[open] [data-dock-modal-close]')
        ->assertNotPresent('dialog[open]')
        ->assertScript('getComputedStyle(document.documentElement).overflowY', 'visible')
        ->assertScript('window.scrollY', $scrolled);

    expect($scrolled)->toBeGreaterThan(0);
})->with(['Abrir diálogo', 'Abrir panel lateral']);

it('keeps the page behind the open sidebar drawer still', function () {
    gallery('light')
        ->resize(960, 640)
        ->click('[aria-label="Abrir barra lateral"]')
        ->assertVisible('#dock-sidebar')
        ->assertScript('getComputedStyle(document.documentElement).overflowY', 'hidden')
        ->keys('#dock-sidebar [aria-current="page"]', 'Escape')
        ->assertScript('getComputedStyle(document.documentElement).overflowY', 'visible');
});
