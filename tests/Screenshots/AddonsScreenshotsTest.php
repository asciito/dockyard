<?php

/*
 * Screenshots of the add-on screens for docs/manual/complementos.md and its
 * English pair. Each capture is taken in Spanish (docs/imagenes) and English
 * (docs/en/images) on the demo installation of DemoData; the legend of
 * every numbered mark is written in the docs. Run with
 * `composer docs:screenshots`.
 */

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Models\AddonDatabase;
use Tests\Support\Screenshots\Annotator;

it('captures the add-on list', function (string $locale) {
    $this->seedDemoData($locale);

    $page = visit(route('addons.index'))->resize(1240, 800);
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Add add-on'), 'within' => '#dock-main', 'badge' => 'top-right'],
        ['n' => 2, 'text' => __('Running'), 'within' => '[wire\\:key="addon-main-db"]', 'badge' => 'top-right'],
        ['n' => 3, 'selector' => '[wire\\:key="addon-main-db"] .ms-auto', 'badge' => 'top-right'],
        ['n' => 4, 'text' => 'TablePlus', 'within' => '[wire\\:key="addon-main-db"]', 'badge' => 'bottom-left'],
    ]);

    Annotator::save($page, 'addons-list', $locale);
})->with(['es', 'en']);

it('captures the dialog that adds an add-on', function (string $locale) {
    $this->seedDemoData($locale);

    $page = visit(route('addons.index'))->resize(1240, 800);
    $page->click(__('Add add-on'))->assertVisible('dialog[open]');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'dialog[open] fieldset', 'badge' => 'top-right'],
        ['n' => 2, 'selector' => 'dialog[open] input[wire\\:model="newName"]', 'closest' => '.row-span-2', 'badge' => 'top-right'],
        ['n' => 3, 'selector' => 'dialog[open] select', 'closest' => '.row-span-2', 'badge' => 'bottom-left'],
        ['n' => 4, 'selector' => 'dialog[open] input[type="number"]', 'closest' => '.row-span-2', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'addons-create', $locale);
})->with(['es', 'en']);

it('captures the connection panel of an add-on', function (string $locale) {
    $this->seedDemoData($locale);

    $page = visit(route('addons.index', ['addon' => 'main-db']))->resize(1240, 800);
    $page->assertVisible('dialog[open]')->assertSee('DB_CONNECTION');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'dialog[open] fieldset > div'],
        ['n' => 2, 'selector' => 'dialog[open] [x-data^="dockCode"]'],
        ['n' => 3, 'selector' => 'dialog[open] dl'],
        ['n' => 4, 'text' => 'TablePlus', 'within' => 'dialog[open]'],
    ]);

    Annotator::save($page, 'addon-connection', $locale);
})->with(['es', 'en']);

it('captures the databases of an add-on', function (string $locale) {
    $this->seedDemoData($locale);
    $addon = app(Dockyard::class)->createAddon(AddonType::MySql, 'mysql', ports: [], credentials: ['password' => 'demo-password', 'root_password' => 'demo-password']);
    AddonDatabase::factory()->for($addon)->create(['name' => 'shop']);
    AddonDatabase::factory()->for($addon)->withUser('blog', 'demo-password')->create(['name' => 'blog']);
    $this->fakeDocker([...$this->demoContainers(), $addon->composeProjectName() => ['mysql' => 'running']]);
    app(Docker::class)->forgetCache();

    $page = visit(route('addons.index', ['addon' => 'mysql', 'panel' => 'databases']))->resize(1240, 800);
    $page->assertVisible('dialog[open] table');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Create database'), 'within' => 'dialog[open]', 'badge' => 'top-right'],
        ['n' => 2, 'selector' => 'dialog[open] tbody tr:nth-child(2) td'],
        ['n' => 3, 'selector' => 'dialog[open] tbody tr:nth-child(3) td:last-child > div', 'badge' => 'bottom-left'],
        ['n' => 4, 'text' => __('Open in :client', ['client' => 'TablePlus']), 'within' => 'dialog[open]', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'addon-databases', $locale);
})->with(['es', 'en']);

it('captures the settings of an add-on', function (string $locale) {
    $this->seedDemoData($locale);

    $page = visit(route('addons.index', ['addon' => 'main-db', 'panel' => 'settings']))->resize(1240, 800);
    $page->assertVisible('dialog[open]')->assertSee(__('Reset data'));
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'selector' => 'dialog[open] input[type="number"]', 'closest' => '.row-span-2', 'badge' => 'top-right'],
        ['n' => 2, 'text' => __('Start when Dockyard opens'), 'within' => 'dialog[open]', 'closest' => '.items-start', 'badge' => 'top-right'],
        ['n' => 3, 'text' => __('Delete'), 'within' => 'dialog[open]', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'addon-settings', $locale);
})->with(['es', 'en']);
