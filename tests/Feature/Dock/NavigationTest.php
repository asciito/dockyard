<?php

/*
 * The navigation of the UI library: tab.group, tabs, tab, tab.panel,
 * breadcrumbs and breadcrumbs.item.
 */

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

function projectTabs(string $tabsAttributes = ''): string
{
    return <<<BLADE
        <dock:tab.group wire:model.live="tab" class="mt-4">
            <dock:tabs {$tabsAttributes}>
                <dock:tab name="overview" icon="squares-2x2">General</dock:tab>
                <dock:tab name="logs">Logs</dock:tab>
            </dock:tabs>
            <p>Aviso entre las pestañas y los paneles</p>
            <dock:tab.panel name="overview">Contenedores</dock:tab.panel>
            <dock:tab.panel name="logs">Salida</dock:tab.panel>
        </dock:tab.group>
        BLADE;
}

test('a tab group binds the selected tab and knows its tabs', function () {
    $group = renderDock(projectTabs())->querySelector('[x-modelable]');

    expect($group->getAttribute('wire:model.live'))->toBe('tab')
        ->and($group->getAttribute('x-modelable'))->toBe('selectedTab')
        ->and($group->getAttribute('x-data'))->toBe('dockTabGroup')
        ->and($group->getAttribute('data-dock-tab-names'))->toBe('["overview","logs"]')
        ->and($group->classList->contains('mt-4'))->toBeTrue();
});

test('tabs follow the WAI-ARIA pattern and point at their panels', function () {
    $document = renderDock(projectTabs('label="Secciones de shop"'));

    $list = $document->querySelector('[role="tablist"]');
    $tabs = $list->querySelectorAll('[role="tab"]');

    expect($list->getAttribute('aria-label'))->toBe('Secciones de shop')
        ->and($list->getAttribute('x-on:keydown'))->toBe('moveTabFocus($event)')
        ->and($tabs->length)->toBe(2);

    foreach ($tabs as $tab) {
        $panel = $document->getElementById($tab->getAttribute('aria-controls'));
        $name = $tab->getAttribute('data-dock-tab');

        expect($tab->tagName)->toBe('BUTTON')
            ->and($tab->getAttribute('type'))->toBe('button')
            ->and($tab->getAttribute('aria-selected'))->toBe('false')
            ->and($tab->getAttribute('tabindex'))->toBe('-1')
            ->and($tab->getAttribute('x-bind:aria-selected'))->toBe("isTabSelected('{$name}') ? 'true' : 'false'")
            ->and($tab->getAttribute('x-bind:tabindex'))->toBe("isTabSelected('{$name}') ? 0 : -1")
            ->and($tab->getAttribute('x-on:click'))->toBe("selectTab('{$name}')")
            ->and($panel->getAttribute('role'))->toBe('tabpanel')
            ->and($panel->getAttribute('aria-labelledby'))->toBe($tab->getAttribute('id'))
            ->and($panel->getAttribute('tabindex'))->toBe('0')
            ->and($panel->hasAttribute('hidden'))->toBeTrue()
            ->and($panel->getAttribute('x-bind:hidden'))->toBe("! isTabSelected('{$name}')");
    }

    expect($tabs->item(0)->querySelector('svg')->getAttribute('aria-hidden'))->toBe('true');
});

test('the ids of tabs and panels come from the binding, so they survive a Livewire render', function () {
    $first = renderDock(projectTabs())->querySelector('[role="tab"]')->getAttribute('id');
    $second = renderDock(projectTabs())->querySelector('[role="tab"]')->getAttribute('id');

    expect($first)->toBe('dock-tab-tab-overview')
        ->and($second)->toBe($first);
});

test('a tab group with its own id names its tabs and panels after it', function () {
    $document = renderDock(<<<'BLADE'
        <dock:tab.group id="t" wire:model.live="tab">
            <dock:tabs>
                <dock:tab name="logs">Logs</dock:tab>
            </dock:tabs>
            <dock:tab.panel name="logs">Salida</dock:tab.panel>
        </dock:tab.group>
        BLADE);

    expect($document->querySelector('[role="tab"]')->getAttribute('id'))->toBe('t-tab-logs')
        ->and($document->querySelector('[role="tabpanel"]')->getAttribute('id'))->toBe('t-panel-logs');
});

test('a tabs variant and size set the look of the list and its tabs', function (string $attributes, string $list, string $tab) {
    $document = renderDock(projectTabs($attributes));

    expect($document->querySelector('[role="tablist"]')->classList->contains($list))->toBeTrue()
        ->and($document->querySelector('[role="tab"]')->classList->contains($tab))->toBeTrue();
})->with([
    'default' => ['', 'border-b', 'h-control-md'],
    'default small' => ['size="sm"', 'overflow-x-auto', 'text-small'],
    'segmented' => ['variant="segmented"', 'bg-surface-sunken', 'aria-selected:bg-surface'],
    'segmented small' => ['variant="segmented" size="sm"', 'h-control-sm', 'flex-1'],
]);

test('tabs with an unknown variant or size fail', function (string $attributes, string $message) {
    expect(fn () => Blade::render(projectTabs($attributes)))->toThrow(ViewException::class, $message);
})->with([
    'variant' => ['variant="pills"', 'Unknown tabs variant [pills]'],
    'size' => ['size="lg"', 'Unknown tabs size [lg]'],
]);

test('a tab or a panel outside a tab group fails', function (string $template, string $message) {
    expect(fn () => Blade::render($template))->toThrow(ViewException::class, $message);
})->with([
    'tab' => ['<dock:tab name="logs">Logs</dock:tab>', 'A tab goes inside a tabs list'],
    'tab without a list' => ['<dock:tab.group><dock:tab name="logs">Logs</dock:tab></dock:tab.group>', 'A tab goes inside a tabs list'],
    'panel' => ['<dock:tab.panel name="logs">Salida</dock:tab.panel>', 'A tab panel goes inside a tab.group'],
]);

test('two tabs with the same name in a group fail', function () {
    $template = <<<'BLADE'
        <dock:tab.group wire:model="tab">
            <dock:tabs>
                <dock:tab name="logs">Logs</dock:tab>
                <dock:tab name="logs">Registro</dock:tab>
            </dock:tabs>
        </dock:tab.group>
        BLADE;

    expect(fn () => Blade::render($template))->toThrow(ViewException::class, 'cannot have two tabs named [logs]');
});

test('breadcrumbs are a named navigation whose last step is the current page', function () {
    $document = renderDock(<<<'BLADE'
        <dock:breadcrumbs class="app-drag">
            <dock:breadcrumbs.item href="/projects" wire:navigate class="app-no-drag">Proyectos</dock:breadcrumbs.item>
            <dock:breadcrumbs.item>shop</dock:breadcrumbs.item>
        </dock:breadcrumbs>
        BLADE);

    $nav = $document->querySelector('nav');
    $items = $nav->querySelectorAll('ol > li');
    $link = $items->item(0)->querySelector('a');
    $current = $items->item(1)->querySelector('[aria-current]');

    expect($nav->getAttribute('aria-label'))->toBe('Ruta')
        ->and($nav->classList->contains('app-drag'))->toBeTrue()
        ->and($items->length)->toBe(2)
        ->and($items->item(0)->classList->contains('app-no-drag'))->toBeTrue()
        ->and($link->getAttribute('href'))->toBe('/projects')
        ->and($link->hasAttribute('wire:navigate'))->toBeTrue()
        ->and($link->classList->contains('app-no-drag'))->toBeFalse()
        ->and(trim($link->textContent))->toBe('Proyectos')
        ->and($current->getAttribute('aria-current'))->toBe('page')
        ->and(trim($current->textContent))->toBe('shop');

    foreach ($items as $item) {
        $separator = $item->querySelector('svg[data-icon="chevron-right"]');

        expect($separator->getAttribute('aria-hidden'))->toBe('true')
            ->and($separator->classList->contains('group-first/crumb:hidden'))->toBeTrue();
    }
});
