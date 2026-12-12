<?php

/*
 * The real screens in a real browser (docs/diseno/accesibilidad.md#como-se-prueba):
 * no accessibility issues of moderate impact or worse in light and dark, with
 * projects and add-ons in different states, so every state is on screen.
 */

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    Http::fake();
    $this->fakeDocker();

    $this->linked('shop');
    $this->linked('blog');
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB', ports: []);

    $this->fakeDocker(['shop' => ['web' => 'running']]);
});

function screen(string $route, array $parameters, string $appearance): mixed
{
    $page = visit(route($route, $parameters));

    return $appearance === 'dark' ? $page->inDarkMode() : $page;
}

it('has no accessibility issues on each screen', function (string $route, array $parameters, string $text, string $appearance) {
    $page = screen($route, $parameters, $appearance)
        ->assertSee($text)
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with([
    'projects' => ['projects.index', [], 'shop'],
    'project, general' => ['projects.show', ['slug' => 'shop'], 'Enrutamiento'],
    'project, services' => ['projects.show', ['slug' => 'shop', 'tab' => 'services'], 'Servicios'],
    'project, compose' => ['projects.show', ['slug' => 'shop', 'tab' => 'compose'], 'compose.yaml'],
    'project, logs' => ['projects.show', ['slug' => 'shop', 'tab' => 'logs'], 'Logs'],
    'project, activity' => ['projects.show', ['slug' => 'shop', 'tab' => 'activity'], 'Actividad'],
    'project, caddy' => ['projects.show', ['slug' => 'shop', 'tab' => 'routing'], 'Configuración de Caddy'],
    'add-ons' => ['addons.index', [], 'main-db'],
    'add-on panel' => ['addons.index', ['addon' => 'main-db'], 'DB_CONNECTION'],
    'add-on settings' => ['addons.index', ['addon' => 'main-db', 'panel' => 'settings'], 'Guardar'],
    'settings' => ['settings', [], 'Entorno'],
    'menu bar' => ['menubar', [], 'shop'],
    'setup assistant, opened again' => ['onboarding', [], 'Comprobaciones'],
])->with(['light', 'dark']);

it('has no accessibility issues on the first steps of the setup assistant', function (string $appearance) {
    $this->freshInstallation();

    $page = screen('onboarding', [], $appearance)
        ->assertSee('Te damos la bienvenida a Dockyard')
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);

    $page->click('Empezar')->assertSee('¿Qué Docker usa Dockyard?')->assertSee('Paso 1 de');

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with(['light', 'dark']);

it('has no accessibility issues with the add-project dialog open', function (string $appearance) {
    $page = screen('projects.index', [], $appearance)
        ->click('Agregar proyecto')
        ->assertVisible('dialog[open]');

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with(['light', 'dark']);

it('moves the focus to the heading of the view it moves to, and not on loading', function () {
    $heading = 'document.activeElement?.matches("h1") ? document.activeElement.textContent.trim() : null';

    visit(route('projects.index'))
        ->assertScript($heading, null)
        ->click('#dock-sidebar a:has-text("Ajustes")')
        ->assertPathIs('/settings')
        ->assertScript($heading, 'Ajustes')
        ->assertNoJavaScriptErrors();
});

it('has no accessibility issues with the launch layer over the window, and keeps the focus in it', function (string $appearance) {
    $this->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    app(Operations::class)->step(OperationKey::launch(), new Message('Waiting for Docker…'));
    $this->fakeDocker(results: ["*'version' '--format'*" => Process::result(exitCode: 1)]);

    $page = screen('projects.index', [], $appearance)
        ->assertVisible('dialog[open]')
        ->assertSee('Esperando a Docker…')
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
    expect($page->script('document.activeElement.textContent.trim()'))->toBe('Seguir sin Docker');

    $page->click('Seguir sin Docker')->assertMissing('dialog[open]');
})->with(['light', 'dark']);

it('has no accessibility issues on the error screen', function (string $appearance) {
    $page = visit('/projects/no-such-project');
    $page = $appearance === 'dark' ? $page->inDarkMode() : $page;

    $page->assertSee('Esta página no existe')->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with(['light', 'dark']);
