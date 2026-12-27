<?php

/*
 * The add-ons and the settings pages in a real browser
 * (docs/diseno/accesibilidad.md#como-se-prueba): no accessibility issues of
 * moderate impact or worse in light and dark, with the panel of an add-on
 * closed and open on each of its sections.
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
    app(Dockyard::class)->createAddon(AddonType::MySql, 'Shop DB', ports: []);

    $this->fakeDocker(['shop' => ['web' => 'running']]);
});

it('has no accessibility issues on each screen', function (string $route, array $parameters, string $text, string $appearance) {
    $page = screen($route, $parameters, $appearance)
        ->assertSee($text)
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with([
    'add-ons' => ['addons.index', [], 'main-db'],
    'add-on panel' => ['addons.index', ['addon' => 'main-db'], 'DB_CONNECTION'],
    'add-on databases' => ['addons.index', ['addon' => 'shop-db', 'panel' => 'databases'], 'Administrador'],
    'add-on settings' => ['addons.index', ['addon' => 'main-db', 'panel' => 'settings'], 'Guardar'],
    'settings' => ['settings', [], 'Entorno'],
])->with(['light', 'dark']);
