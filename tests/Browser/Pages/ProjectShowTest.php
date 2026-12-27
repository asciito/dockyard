<?php

/*
 * The project page in a real browser (docs/diseno/accesibilidad.md#como-se-prueba):
 * no accessibility issues of moderate impact or worse on any of its tabs, in
 * light and dark.
 */

use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake();
    $this->fakeDocker();

    $this->linked('shop');
    $this->linked('blog');

    $this->fakeDocker(['shop' => ['web' => 'running']]);
});

it('has no accessibility issues on each screen', function (string $route, array $parameters, string $text, string $appearance) {
    $page = screen($route, $parameters, $appearance)
        ->assertSee($text)
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with([
    'project, general' => ['projects.show', ['slug' => 'shop'], 'Enrutamiento'],
    'project, services' => ['projects.show', ['slug' => 'shop', 'tab' => 'services'], 'Servicios'],
    'project, compose' => ['projects.show', ['slug' => 'shop', 'tab' => 'compose'], 'compose.yaml'],
    'project, logs' => ['projects.show', ['slug' => 'shop', 'tab' => 'logs'], 'Logs'],
    'project, activity' => ['projects.show', ['slug' => 'shop', 'tab' => 'activity'], 'Actividad'],
    'project, caddy' => ['projects.show', ['slug' => 'shop', 'tab' => 'routing'], 'Configuración de Caddy'],
])->with(['light', 'dark']);
