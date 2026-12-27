<?php

/*
 * The overlays of the component gallery in a real browser: what the top layer,
 * the scroll and the window do with a modal, a flyout and the toasts.
 */

use App\View\Toast;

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

// The system draws and drags the title bar. Electron keeps a drag zone where it was until the window
// lays out again, so one in the page would end up over the controls that scroll or open under it.
it('has no drag zones, with or without a modal open', function (?string $trigger) {
    $page = gallery('light');

    if ($trigger !== null) {
        $page->click($trigger)->assertVisible('dialog[open]');
    }

    $page->assertScript('[...document.querySelectorAll("*")].some((element) => getComputedStyle(element).getPropertyValue("app-region") === "drag")', false);
})->with([null, 'Abrir diálogo', 'Abrir panel lateral']);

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
