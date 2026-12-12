<?php

/*
 * Screenshots of the menu bar panel and the launch layer for
 * docs/manual/uso-diario.md and its English pair. Each capture is taken in
 * Spanish (docs/imagenes) and English (docs/en/images) on the demo
 * installation of DemoData; the legend of every numbered mark is written in
 * the docs. Run with `composer docs:screenshots`.
 */

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use Illuminate\Support\Facades\Process;
use Tests\Support\Screenshots\Annotator;

it('captures the menu bar panel', function (string $locale) {
    $this->seedDemoData($locale);

    $page = visit(route('menubar'))->resize(300, 460);
    $page->assertSee('shop')->hover('[wire\\:key="menubar-project-shop"]');
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Stop the router'), 'closest' => '[data-dock-menu-row]', 'badge' => 'top-right'],
        ['n' => 2, 'selector' => '[wire\\:key="menubar-project-shop"] [data-dock-menu-actions]', 'badge' => 'top-right'],
        ['n' => 3, 'selector' => '[data-dock-menu-row]', 'badge' => 'bottom-right'],
        ['n' => 4, 'text' => __('Quit'), 'closest' => '[data-dock-menu-row]', 'badge' => 'top-right'],
    ]);

    Annotator::save($page, 'menubar-panel', $locale);
})->with(['es', 'en']);

it('captures the launch layer', function (string $locale) {
    $this->seedDemoData($locale);
    $this->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    app(Operations::class)->step(OperationKey::launch(), new Message('Waiting for Docker…'));
    $this->fakeDocker($this->demoContainers(), ["*'version' '--format'*" => Process::result(exitCode: 1)]);

    $page = visit(route('projects.index'))->resize(1240, 800);
    $page->assertVisible('dialog[open]')->assertSee(__('Waiting for Docker…'));
    $page = Annotator::prepare($page);

    Annotator::annotate($page, [
        ['n' => 1, 'text' => __('Waiting for Docker…'), 'within' => 'dialog[open]'],
        ['n' => 2, 'text' => __('Continue without Docker'), 'within' => 'dialog[open]'],
    ]);

    Annotator::save($page, 'launch-layer', $locale);
})->with(['es', 'en']);
