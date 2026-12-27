<?php

/*
 * The project list in a real browser: selecting projects for the bulk
 * actions (patrones.md#acciones-en-grupo).
 */

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake();
    $this->fakeDocker();

    $this->linked('shop');
    $this->linked('blog');
    $this->fakeDocker(['shop' => ['web' => 'running']]);
});

it('selects every project or some, and the box for all of them follows', function () {
    $page = visit(route('projects.index'))
        ->click('Seleccionar todos')
        ->assertSee('2 seleccionados')
        ->assertChecked('[aria-label="Seleccionar shop"]')
        ->assertChecked('[aria-label="Seleccionar blog"]')
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);

    $page->click('Seleccionar todos')
        ->assertDontSee('2 seleccionados')
        ->assertNotChecked('[aria-label="Seleccionar shop"]')
        ->click('[aria-label="Seleccionar blog"]')
        ->assertSee('1 seleccionado')
        ->click('[aria-label="Seleccionar shop"]')
        ->assertChecked('Seleccionar todos')
        ->assertNoJavaScriptErrors();
});

it('cuts the status short when the service it names is long, in the card and in the header of the project', function () {
    $this->startOperation(OperationKey::project('shop'), OperationLabel::RestartingService, 'scheduled-reports-worker-for-every-customer');
    $box = fn (string $selector): string => "document.querySelector('{$selector}').getBoundingClientRect()";
    $status = $box('[title^="Reiniciando scheduled"]');

    visit(route('projects.index'))
        ->assertScript("{$box('a[href$="/shop"]:not([tabindex])')}.right <= {$status}.left", true)
        ->assertScript("document.querySelector('a[href$=\"/shop\"]:not([tabindex])').parentElement.clientWidth > 20", true)
        ->navigate(route('projects.show', 'shop'))
        ->resize(480, 800)
        ->assertScript("{$status}.right <= {$box('[data-dock-page-actions]')}.left || {$status}.bottom <= {$box('[data-dock-page-actions]')}.top", true)
        ->assertNoJavaScriptErrors();
});
