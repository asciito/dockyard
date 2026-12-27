<?php

/*
 * The project page in a real browser: each tab is a component of its own
 * that the page mounts when the tab is chosen, and the General tab opens a
 * dialog that belongs to the page.
 */

use App\Dockyard\Docker\Docker;
use App\Dockyard\Operations\OperationKey;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
    Http::fake();
});

it('mounts the tab the user chooses', function () {
    $this->linked('shop');

    visit(route('projects.show', 'shop'))
        ->assertSee('Enrutamiento')
        ->click('Caddy')
        ->assertSee('Configuración de Caddy')
        ->assertScript('location.search', '?tab=routing')
        ->click('General')
        ->assertSee('Enrutamiento')
        ->assertNoJavaScriptErrors();
});

it('opens the page dialog that changes the domain from the general tab', function () {
    $this->linked('shop');

    visit(route('projects.show', 'shop'))
        ->click('Cambiar dominio…')
        ->assertVisible('dialog[open]')
        ->assertSee('¿Cambiar el dominio de shop?')
        ->assertNoJavaScriptErrors();
});

it('stops one service with the keyboard and keeps the buttons in place, disabled, while it runs', function () {
    $this->fakeDocker(['shop' => ['web' => 'running', 'db' => 'running']], $this->operationLaunches());
    $this->linked('shop');

    visit(route('projects.show', 'shop'))
        ->keys('[aria-label="Detener db"]', 'Enter')
        ->assertSee('Deteniendo db…')
        ->assertScript(eventually("document.querySelector('[aria-label=\"Detener db\"]')?.matches(':disabled[aria-busy=\"true\"]')"), true)
        ->assertScript("document.querySelector('[aria-label=\"Detener web\"]').matches(':disabled:not([aria-busy])')", true)
        ->assertNoJavaScriptErrors();

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:service', '--', 'stop', 'db', 'shop']);
});

it('shows the whole focus ring of the buttons in the last row of a card with a table', function () {
    $this->fakeDocker(['shop' => ['web' => 'running', 'db' => 'running']]);
    $this->linked('shop');

    visit(route('projects.show', 'shop'))
        ->assertScript(showsItsWholeFocusRing('[aria-label="Detener web"]'), true)
        ->assertScript(showsItsWholeFocusRing('[aria-label="Detener db"]'), true)
        ->assertNoJavaScriptErrors();
});

it('scrolls the containers inside their card when the window is narrow', function () {
    $project = $this->linked('shop');
    $this->fakeDocker(results: [$this->dockerCommand("'ps' '-a'*") => Process::result(json_encode([
        'ID' => 'a1', 'State' => 'running', 'Status' => 'Up About an hour (unhealthy)',
        'Image' => 'serversideup/php:8.4-fpm-nginx-alpine',
        'ComposeProject' => $project->composeProjectName(), 'ComposeService' => 'web',
    ]))]);
    app(Docker::class)->forgetCache();

    visit(route('projects.show', 'shop'))
        ->resize(480, 700)
        ->assertPresent('[aria-label="Detener web"]')
        ->assertScript("(() => { const table = document.querySelector('table').parentElement; return table.scrollWidth > table.clientWidth; })()", true)
        ->assertNoJavaScriptErrors();
});

it('follows the container logs live and pauses them', function () {
    $this->linked('shop');
    $this->fakeDocker(results: ["*'logs'*" => Process::result('shop-web-1  | GET / 200')]);

    visit(route('projects.show', ['slug' => 'shop', 'tab' => 'logs']))
        ->assertSee('GET / 200')
        ->assertSee('En vivo')
        ->click('Pausar')
        ->assertSee('En pausa')
        ->assertSee('Seguir')
        ->assertScript("Livewire.all().find((c) => c.name === 'container-logs').\$wire.paused", true)
        ->assertNoJavaScriptErrors();
});
