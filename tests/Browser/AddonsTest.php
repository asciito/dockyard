<?php

/*
 * The add-ons page in a real browser: the panel is a component of its own,
 * mounted for the add-on in the address, and its sections are components
 * mounted only while on screen.
 */

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Models\AddonDatabase;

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

it('opens the dialogs of a database over the panel, and Escape closes only them', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::MySql, 'Main DB', ports: []);
    AddonDatabase::factory()->for($addon)->create(['name' => 'shop']);
    $this->fakeDocker(['dockyard-addon-main-db' => ['mysql' => 'running']]);
    app(Docker::class)->forgetCache();

    $page = visit(route('addons.index', ['addon' => 'main-db', 'panel' => 'databases']))
        ->click('button[aria-label="Conexión de shop"]')
        ->assertSee('DB_DATABASE=shop');

    $page->keys('dialog[open][data-variant="dialog"] input[value="network"]', 'Escape');

    $page->assertMissing('dialog[open][data-variant="dialog"]')
        ->assertVisible('dialog[open][data-variant="flyout"]')
        ->click('button:has-text("Crear base de datos")')
        ->type('input[wire\\:model="newDatabase"]', 'my shop')
        ->click('dialog[open][data-variant="dialog"] button[type="submit"]')
        ->assertSee('solo puede tener letras')
        ->assertScript(eventually('document.activeElement?.getAttribute("wire:model") === "newDatabase"'), true)
        ->assertNoJavaScriptErrors();
});

// 480 px is the smallest window at 200 % zoom.
it('keeps every section of a database within reach at 200 % zoom', function () {
    app(Dockyard::class)->createAddon(AddonType::MySql, 'Main DB', ports: []);

    visit(route('addons.index', ['addon' => 'main-db', 'panel' => 'databases']))
        ->resize(480, 640)
        ->assertVisible('dialog[open]')
        ->assertScript('(() => { const panel = document.querySelector(\'dialog[open][data-variant="flyout"]\'); return panel.scrollWidth <= panel.clientWidth; })()', true)
        ->keys('[role="tab"]:has-text("Bases de datos")', 'End')
        ->assertSee('Actividad')
        ->assertScript('(() => { const tab = document.activeElement.getBoundingClientRect(); const list = document.activeElement.parentElement.getBoundingClientRect(); return tab.left >= list.left && tab.right <= list.right; })()', true)
        ->assertNoJavaScriptErrors();
});

it('shows the whole focus ring of the buttons in the last row of a table', function () {
    app(Dockyard::class)->createAddon(AddonType::MySql, 'Main DB', ports: []);

    visit(route('addons.index', ['addon' => 'main-db', 'panel' => 'databases']))
        ->assertVisible('dialog[open]')
        ->assertScript(showsItsWholeFocusRing('[aria-label="Abrir la base de datos dockyard en TablePlus"]'), true)
        ->assertNoJavaScriptErrors();
});
