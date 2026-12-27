<?php

/*
 * The screens outside the pages of the sidebar in a real browser
 * (docs/diseno/accesibilidad.md#como-se-prueba): no accessibility issues of
 * moderate impact or worse in light and dark on the menu bar panel, the
 * setup assistant and the error screen.
 */

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake();
    $this->fakeDocker();

    $this->linked('shop');
    $this->linked('blog');
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB', ports: []);

    $this->fakeDocker(['shop' => ['web' => 'running']]);
});

it('has no accessibility issues on each screen', function (string $route, array $parameters, string $text, string $appearance) {
    $page = screen($route, $parameters, $appearance)
        ->assertSee($text)
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with([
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

it('has no accessibility issues on the error screen', function (string $appearance) {
    $page = visit('/projects/no-such-project');
    $page = $appearance === 'dark' ? $page->inDarkMode() : $page;

    $page->assertSee('Esta página no existe')->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with(['light', 'dark']);
