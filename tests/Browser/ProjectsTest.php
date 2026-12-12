<?php

/*
 * The project list in a real browser: selecting projects for the bulk
 * actions (patrones.md#acciones-en-grupo).
 */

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
