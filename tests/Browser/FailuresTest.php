<?php

/*
 * A request of the window that fails ends in a toast, never in Livewire's
 * error dialog, and the window keeps working (resources/js/dock/requests.js).
 */

use App\View\Toast;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['app.debug' => false]);
    Exceptions::fake();
});

it('turns a failed action into a toast and keeps the page working', function () {
    $page = visit(route('gallery'))
        ->click('Fallar una acción')
        ->assertSee('Dockyard tuvo un problema y no pudo terminar.')
        ->assertMissing('#livewire-error')
        ->assertNoJavaScriptErrors();

    $page->click('Fallar un sondeo')->assertPresent('[data-failing-poll]');
});

it('shows a single toast however many polls fail', function () {
    $page = visit(route('gallery'))->click('Fallar un sondeo');

    $page->wait(3.5)
        ->assertMissing('#livewire-error')
        ->assertScript('document.querySelectorAll("[data-dock-toasts] [x-show=\'toast.visible\']:not([style*=\'display: none\'])").length', 1);
});

it('shows a failure in the menu bar panel as a notice above its menu, one at a time', function () {
    Http::fake();
    $this->fakeDocker();

    $page = visit(route('menubar'))->assertPresent('[role="menu"]');

    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'danger', text: 'Primer fallo' })");
    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'danger', text: 'Segundo fallo' })");
    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'success', text: 'Todo bien' })");

    $page->assertSee('Segundo fallo')
        ->assertDontSee('Primer fallo')
        ->assertDontSee('Todo bien')
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);

    $page->click('[aria-label="Cerrar aviso"]')->assertMissing('[data-dock-menubar-notice]');
});
