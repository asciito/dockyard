<?php

/*
 * Settings in a real browser: the environment, the preferences and the
 * maintenance are components of their own on one page.
 */

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker(results: [...$this->certificateTools(), ...$this->operationLaunches()]);
    Http::fake();
});

it('shows an operation the preferences started in the environment at once', function () {
    visit(route('settings'))
        ->assertSee('Entorno')
        ->fill('Puerto HTTP', '8080')
        ->click('Guardar cambios')
        ->assertSeeIn('[wire\\:name="settings.environment"]', 'Recargando la configuración de Caddy…')
        ->assertNoJavaScriptErrors();
});

it('shows how an operation ended after moving to another page', function () {
    $page = visit(route('settings'))
        ->click('[aria-label="Iniciar router"]')
        ->assertSee('Iniciando el router…')
        ->click('Proyectos')
        ->assertPathIs('/');

    app(Operations::class)->finish(OperationKey::router(), true);

    $page->assertSee('Se inició el router')
        ->assertNoJavaScriptErrors();
});

it('opens the router log from the router row', function () {
    $page = visit(route('settings'))
        ->click('Registro')
        ->assertVisible('dialog[open]')
        ->assertSee('Registro del router')
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
});

it('lists the leftover volumes and confirms each deletion by name', function () {
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result($this->dockerVolumeLsOutput(
        ['blog_node_modules' => ['com.docker.compose.project' => 'blog', 'dev.dockyard.generated' => 'true']],
    ))]);

    $page = visit(route('settings'));
    $page->script("document.querySelector('#leftover-volumes').scrollIntoView()");

    $page->assertSee('blog_node_modules')
        ->click('Eliminar…')
        ->assertVisible('dialog[open]')
        ->assertSee('¿Eliminar el volumen blog_node_modules?')
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
});
