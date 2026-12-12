<?php

/*
 * The project page in a real browser: each tab is a component of its own
 * that the page mounts when the tab is chosen, and the General tab opens a
 * dialog that belongs to the page.
 */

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
