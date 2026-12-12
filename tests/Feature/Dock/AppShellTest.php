<?php

/*
 * The window structure of the UI library: app-shell, the sidebar and its
 * parts, and the appearance.
 */

use Dom\Node;

function mainWindow(string $sidebarAttributes = 'collapsible'): string
{
    return <<<BLADE
        <dock:app-shell title="Proyectos">
            <x-slot:sidebar>
                <dock:sidebar {$sidebarAttributes}>
                    <dock:sidebar.brand href="/projects" wire:navigate />
                    <dock:sidebar.nav label="Secciones">
                        <dock:sidebar.item href="/projects" icon="squares-2x2" current wire:navigate>Proyectos</dock:sidebar.item>
                        <dock:sidebar.item href="/settings" icon="cog-6-tooth">Ajustes</dock:sidebar.item>
                    </dock:sidebar.nav>
                    <dock:sidebar.spacer />
                    <p>Router</p>
                </dock:sidebar>
            </x-slot:sidebar>
            <p>La vista</p>
        </dock:app-shell>
        BLADE;
}

test('the app shell is the whole window: title, appearance before the styles, landmarks and toasts', function () {
    $document = renderDock(mainWindow());
    $head = $document->head;
    $scripts = $head->querySelectorAll('script');

    expect($document->documentElement->getAttribute('lang'))->toBe('es')
        ->and($document->title)->toBe('Proyectos · Dockyard')
        ->and($scripts->length)->toBe(2)
        ->and($scripts->item(0)->textContent)->toContain('data-dock-sidebar-collapsed')
        ->and($scripts->item(0)->textContent)->toContain("'dockyard.sidebar.collapsed'")
        ->and($scripts->item(1)->textContent)->toContain('"dockyard.appearance"')
        ->and($document->body->getAttribute('x-data'))->toBe('dockShell')
        ->and($document->querySelectorAll('main')->length)->toBe(1)
        ->and($document->querySelector('main')->getAttribute('id'))->toBe('dock-main')
        ->and($document->querySelector('main')->textContent)->toContain('La vista')
        ->and($document->querySelector('[data-dock-toasts]'))->not->toBeNull();
});

test('the app shell starts with a link that skips to the content', function () {
    $skip = renderDock(mainWindow())->body->querySelector('a');

    expect($skip->getAttribute('href'))->toBe('#dock-main')
        ->and(trim($skip->textContent))->toBe('Saltar al contenido');
});

test('the window bar is always visible above the sidebar and leaves room for the macOS buttons', function () {
    $document = renderDock(mainWindow());
    $bar = $document->querySelector('[data-dock-titlebar]');

    expect($bar->localName)->toBe('header')
        ->and($bar->classList->contains('fixed'))->toBeTrue()
        ->and($bar->classList->contains('z-(--z-titlebar)'))->toBeTrue()
        ->and($bar->classList->contains('lg:hidden'))->toBeFalse()
        ->and($bar->classList->contains('ps-20'))->toBeTrue()
        ->and($bar->classList->contains('app-drag'))->toBeTrue()
        ->and($bar->textContent)->toContain('Proyectos')
        ->and($bar->compareDocumentPosition($document->getElementById('dock-sidebar')) & Node::DOCUMENT_POSITION_FOLLOWING)->toBeTruthy();
});

test('below lg the window bar opens and closes the sidebar', function () {
    $toggle = renderDock(mainWindow())->querySelector('[data-dock-titlebar] [aria-label="Abrir barra lateral"]');

    expect($toggle->classList->contains('lg:hidden'))->toBeTrue()
        ->and($toggle->getAttribute('aria-controls'))->toBe('dock-sidebar')
        ->and($toggle->getAttribute('aria-expanded'))->toBe('false')
        ->and($toggle->getAttribute('x-bind:aria-expanded'))->toBe("sidebarOpen ? 'true' : 'false'")
        ->and($toggle->getAttribute('x-on:click'))->toBe('toggleSidebar()');
});

test('an app shell without a sidebar has an empty window bar', function () {
    $document = renderDock('<dock:app-shell><p>Sola</p></dock:app-shell>');
    $bar = $document->querySelector('[data-dock-titlebar]');

    expect($document->title)->toBe('Dockyard')
        ->and($bar->getAttribute('aria-hidden'))->toBe('true')
        ->and($bar->classList->contains('app-drag'))->toBeTrue()
        ->and($bar->childElementCount)->toBe(0)
        ->and($document->querySelector('[aria-controls="dock-sidebar"]'))->toBeNull();
});

test('the sidebar is a drawer below lg that traps the focus and closes with Escape', function () {
    $document = renderDock(mainWindow());
    $sidebar = $document->getElementById('dock-sidebar');
    $backdrop = $document->querySelector('[data-dock-sidebar-backdrop]');

    expect($sidebar->hasAttribute('data-dock-sidebar'))->toBeTrue()
        ->and($sidebar->getAttribute('x-bind:data-open'))->toBe('sidebarOpen')
        ->and($sidebar->getAttribute('x-trap.inert'))->toBe('sidebarOpen')
        ->and($sidebar->getAttribute('x-on:keydown.escape'))->toBe('closeSidebar()')
        ->and($sidebar->classList->contains('max-lg:invisible'))->toBeTrue()
        ->and($sidebar->classList->contains('max-lg:data-open:visible'))->toBeTrue()
        ->and($sidebar->classList->contains('lg:sidebar-collapsed:w-sidebar-collapsed-width'))->toBeTrue()
        ->and($backdrop->getAttribute('x-show'))->toBe('sidebarOpen')
        ->and($backdrop->getAttribute('x-on:click'))->toBe('closeSidebar()')
        ->and($backdrop->getAttribute('aria-hidden'))->toBe('true');
});

test('the open drawer marks the body so the drag zones under it let the clicks through', function () {
    $body = renderDock(mainWindow())->body;

    expect($body->getAttribute('x-bind:data-dock-sidebar-open'))->toBe('sidebarOpen');
});

test('the sidebar is a named landmark, so its brand and foot are in one', function () {
    $sidebar = renderDock(mainWindow())->getElementById('dock-sidebar');

    expect($sidebar->localName)->toBe('aside')
        ->and($sidebar->getAttribute('aria-label'))->toBe('Barra lateral')
        ->and($sidebar->textContent)->toContain('Router');
});

test('from lg the window bar has a button to fold the sidebar and another to unfold it', function () {
    $document = renderDock(mainWindow());
    $collapse = $document->querySelector('[data-dock-titlebar] [data-dock-sidebar-collapse]');
    $expand = $document->querySelector('[data-dock-titlebar] [data-dock-sidebar-expand]');

    expect($document->getElementById('dock-sidebar')->hasAttribute('data-collapsible'))->toBeTrue()
        ->and($document->querySelector('#dock-sidebar button'))->toBeNull()
        ->and($collapse->getAttribute('aria-label'))->toBe('Plegar barra lateral')
        ->and($collapse->getAttribute('aria-expanded'))->toBe('true')
        ->and($collapse->getAttribute('aria-controls'))->toBe('dock-sidebar')
        ->and($collapse->getAttribute('x-on:click'))->toBe('collapseSidebar()')
        ->and($collapse->classList->contains('lg:sidebar-collapsed:hidden'))->toBeTrue()
        ->and($expand->getAttribute('aria-label'))->toBe('Desplegar barra lateral')
        ->and($expand->getAttribute('aria-expanded'))->toBe('false')
        ->and($expand->getAttribute('x-on:click'))->toBe('expandSidebar()')
        ->and($expand->classList->contains('max-lg:hidden'))->toBeTrue()
        ->and($expand->classList->contains('lg:not-sidebar-collapsed:hidden'))->toBeTrue();
});

test('a sidebar that is not collapsible hides the buttons that fold it', function () {
    $document = renderDock(mainWindow(''));
    $collapse = $document->querySelector('[data-dock-sidebar-collapse]');
    $expand = $document->querySelector('[data-dock-sidebar-expand]');

    expect($document->getElementById('dock-sidebar')->hasAttribute('data-collapsible'))->toBeFalse()
        ->and($collapse->classList->contains('lg:not-sidebar-collapsible:hidden'))->toBeTrue()
        ->and($expand->classList->contains('lg:not-sidebar-collapsed:hidden'))->toBeTrue();
});

test('the brand links home with the logo as decoration and the name as text', function () {
    $brand = renderDock(mainWindow())->querySelector('#dock-sidebar a');
    $logo = $brand->querySelector('img');

    expect($brand->getAttribute('href'))->toBe('/projects')
        ->and($brand->hasAttribute('wire:navigate'))->toBeTrue()
        ->and(trim($brand->textContent))->toBe('Dockyard')
        ->and($logo->getAttribute('alt'))->toBe('')
        ->and($logo->getAttribute('aria-hidden'))->toBe('true')
        ->and($logo->classList->contains('w-7'))->toBeTrue()
        ->and($logo->getAttribute('src'))->toStartWith('data:image/png;base64,');
});

test('the sidebar navigation is a named list that marks the current section', function () {
    $nav = renderDock(mainWindow())->querySelector('nav[aria-label="Secciones"]');
    $links = $nav->querySelectorAll('li > a');
    $current = $links->item(0);
    $other = $links->item(1);

    expect($links->length)->toBe(2)
        ->and($current->getAttribute('href'))->toBe('/projects')
        ->and($current->getAttribute('aria-current'))->toBe('page')
        ->and($current->hasAttribute('wire:navigate'))->toBeTrue()
        ->and($current->classList->contains('bg-accent-soft'))->toBeTrue()
        ->and($current->classList->contains('text-accent-ink'))->toBeTrue()
        ->and($other->hasAttribute('aria-current'))->toBeFalse()
        ->and($other->classList->contains('hover:bg-hover'))->toBeTrue();
});

test('a sidebar item shows a name with an ampersand as written in its tooltip', function () {
    $item = renderDock(<<<'BLADE'
        <dock:sidebar.item href="/logs" icon="cog-6-tooth">{{ 'Logs & events' }}</dock:sidebar.item>
        BLADE)->querySelector('li > a');

    expect($item->querySelector('span.truncate')->textContent)->toBe('Logs & events')
        ->and($item->querySelector('[popover]')->textContent)->toBe('Logs & events');
});

test('a folded sidebar item keeps its name and shows it in a tooltip', function () {
    $item = renderDock(mainWindow())->querySelector('nav li > a');
    $label = $item->querySelector('span.truncate');
    $bubble = $item->querySelector('[popover]');

    expect($label->textContent)->toBe('Proyectos')
        ->and($item->querySelector('svg')->getAttribute('aria-hidden'))->toBe('true')
        ->and($bubble->textContent)->toBe('Proyectos')
        ->and($bubble->getAttribute('aria-hidden'))->toBe('true')
        ->and($bubble->getAttribute('data-position'))->toBe('right');
});
