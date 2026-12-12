<?php

/*
 * The add-ons page in a real browser: the panel is a component of its own,
 * mounted for the add-on in the address, and its sections are components
 * mounted only while on screen.
 */

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;

beforeEach(function () {
    $this->fakeDocker();
});

// A changed tab list used to reset the selected tab, and Livewire got the panel as null.
it('opens the connection panel of an add-on', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB', ports: []);

    visit(route('addons.index'))
        ->click('Conexión')
        ->assertVisible('dialog[open]')
        ->assertSee('DB_CONNECTION')
        ->assertNoJavaScriptErrors()
        ->assertScript('location.search', '?addon=main-db');
});

it('shows a section of the panel when its tab is chosen, and forgets it on closing', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB', ports: []);

    $page = visit(route('addons.index', ['addon' => 'main-db']))
        ->assertVisible('dialog[open]')
        ->click('[role="tab"]:has-text("Ajustes")')
        ->assertSee('Guardar')
        ->assertScript('location.search', '?addon=main-db&panel=settings');

    // The confirmation opens over the panel, and cancelling it leaves the panel open.
    $page->click('button[wire\\:click*="confirmingReset"]')
        ->assertVisible('dialog[open][role="alertdialog"]')
        ->click('dialog[open][role="alertdialog"] button:has-text("Cancelar")')
        ->assertMissing('dialog[open][role="alertdialog"]')
        ->assertVisible('dialog[open][data-variant="flyout"]');

    $page->click('dialog[open][data-variant="flyout"] > div > [data-dock-modal-close]')
        ->assertMissing('dialog[open]')
        ->assertNoJavaScriptErrors()
        ->assertScript('location.search', '');
});

it('starts a new section of the panel at the top', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres, 'Main DB', ports: []);

    $body = 'document.querySelector(\'dialog[open][data-variant="flyout"] [data-dock-modal-body]\')';

    $page = visit(route('addons.index', ['addon' => 'main-db']))
        ->resize(960, 480)
        ->assertVisible('dialog[open]')
        ->assertScript("{$body}.scrollHeight > {$body}.clientHeight", true);

    $page->script("{$body}.scrollTop = {$body}.scrollHeight");

    $page->assertScript("{$body}.scrollTop > 0", true)
        ->click('[role="tab"]:has-text("Ajustes")')
        ->assertSee('Guardar')
        ->assertScript("{$body}.scrollTop", 0)
        ->assertNoJavaScriptErrors();
});

it('opens the dialog that adds an add-on with the chosen type', function () {
    visit(route('addons.index'))
        ->click('Redis')
        ->assertVisible('dialog[open]')
        ->assertSee('Es el host en la red: redis:6379.')
        ->assertNoJavaScriptErrors();
});
