<?php

use App\Dockyard\Dockyard;

beforeEach(function () {
    $this->fakeDocker();
});

test('the project list shows each project with its domain and framework', function () {
    $this->linked('shop', files: ['composer.json' => '{"require":{"laravel/framework":"^12"}}']);

    $this->get('/')->assertOk()->assertSee('Proyectos')->assertSee('shop.localhost')->assertSee('Laravel');
});

test('the project page of an unknown project is not found', function () {
    $this->get('/projects/missing')->assertNotFound();
});

test('the settings page shows the local certificate authority', function () {
    $this->get('/settings')->assertOk()
        ->assertSee('Autoridad certificadora local')
        ->assertSee('Volver a comprobar')
        ->assertSee('Guardar cambios')
        ->assertSee('Apariencia')
        ->assertSee('Detener todo');
});

test('the add on page invites to create the first one', function () {
    $this->get('/addons')->assertOk()->assertSee('Aún no hay complementos');
});

test('every page is in the chosen language', function () {
    app(Dockyard::class)->updateSettings(['locale' => 'en']);

    $this->get('/settings')->assertOk()->assertSee('<html lang="en"', escape: false)->assertSee('Language');
});
