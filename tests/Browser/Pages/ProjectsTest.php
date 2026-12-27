<?php

/*
 * The project list in a real browser (docs/diseno/accesibilidad.md#como-se-prueba):
 * no accessibility issues of moderate impact or worse in light and dark, with
 * projects in different states, with the dialog that adds one open and with
 * the launch layer over the window. Moving to another view takes the focus to
 * its heading.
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

it('has no accessibility issues on each screen', function (string $route, array $parameters, string $text, string $appearance) {
    $page = screen($route, $parameters, $appearance)
        ->assertSee($text)
        ->assertNoJavaScriptErrors();

    settled($page)->assertNoAccessibilityIssues(ACCESSIBILITY_LEVEL);
})->with([
    'projects' => ['projects.index', [], 'shop'],
])->with(['light', 'dark']);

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
