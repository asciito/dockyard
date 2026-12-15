<?php

/*
 * The window structure of the UI library: app-shell, the sidebar and its
 * parts, and the appearance.
 */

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

test('the main window leaves the title bar to the system: no window bar and no drag zones', function () {
    $document = renderDock(mainWindow());

    expect($document->querySelector('[data-dock-titlebar]'))->toBeNull()
        ->and($document->querySelector('.app-drag'))->toBeNull()
        ->and($document->documentElement->classList->contains('scroll-pt-10'))->toBeFalse()
        ->and($document->querySelector('#dock-sidebar > [aria-hidden="true"].h-10'))->toBeNull();
});

test('below lg a floating button opens the sidebar and another on its edge closes it', function () {
    $document = renderDock(mainWindow());
    $open = $document->querySelector('#dock-sidebar [data-dock-sidebar-open-button]');
    $close = $document->querySelector('#dock-sidebar [data-dock-sidebar-close-button]');

    expect($open->getAttribute('aria-label'))->toBe('Abrir barra lateral')
        ->and($open->getAttribute('aria-controls'))->toBe('dock-sidebar')
        ->and($open->getAttribute('aria-expanded'))->toBe('false')
        ->and($open->getAttribute('x-on:click'))->toBe('openSidebar()')
        ->and($open->classList->contains('lg:hidden'))->toBeTrue()
        ->and($open->classList->contains('group-data-open/sidebar:hidden'))->toBeTrue()
        ->and($open->classList->contains('max-lg:visible'))->toBeTrue()
        ->and($open->classList->contains('-end-10'))->toBeTrue()
        ->and($open->querySelector('[popover]')->textContent)->toBe('Abrir barra lateral')
        ->and($close->getAttribute('aria-label'))->toBe('Cerrar barra lateral')
        ->and($close->getAttribute('aria-expanded'))->toBe('true')
        ->and($close->getAttribute('x-on:click'))->toBe('closeSidebar()')
        ->and($close->classList->contains('lg:hidden'))->toBeTrue()
        ->and($close->classList->contains('not-group-data-open/sidebar:hidden'))->toBeTrue()
        ->and($close->classList->contains('-end-4'))->toBeTrue();
});

test('the floating buttons of the sidebar are round, raised and stay with it above the sticky header', function () {
    $document = renderDock(mainWindow());
    $sidebar = $document->getElementById('dock-sidebar');
    $buttons = $sidebar->querySelectorAll('[data-dock-sidebar-button]');

    expect($buttons->length)->toBe(4)
        ->and($sidebar->classList->contains('group/sidebar'))->toBeTrue()
        ->and($sidebar->classList->contains('lg:z-(--z-sidebar)'))->toBeTrue();

    foreach ($buttons as $button) {
        expect($button->localName)->toBe('button')
            ->and($button->getAttribute('type'))->toBe('button')
            ->and($button->classList->contains('absolute'))->toBeTrue()
            ->and($button->classList->contains('top-3'))->toBeTrue()
            ->and($button->classList->contains('size-control-sm'))->toBeTrue()
            ->and($button->classList->contains('rounded-full'))->toBeTrue()
            ->and($button->classList->contains('bg-surface-raised'))->toBeTrue()
            ->and($button->classList->contains('shadow-md'))->toBeTrue()
            ->and($button->classList->contains('focus-visible:focus-ring'))->toBeTrue()
            ->and($button->querySelector('svg')->getAttribute('aria-hidden'))->toBe('true');
    }
});

test('an app shell without a sidebar has no sidebar buttons', function () {
    $document = renderDock('<dock:app-shell><p>Sola</p></dock:app-shell>');

    expect($document->title)->toBe('Dockyard')
        ->and($document->querySelector('[data-dock-titlebar]'))->toBeNull()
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

test('the open drawer marks the body so the page behind it does not scroll', function () {
    $body = renderDock(mainWindow())->body;

    expect($body->getAttribute('x-bind:data-dock-sidebar-open'))->toBe('sidebarOpen');
});

test('the sidebar is a named landmark, so its brand and foot are in one', function () {
    $sidebar = renderDock(mainWindow())->getElementById('dock-sidebar');

    expect($sidebar->localName)->toBe('aside')
        ->and($sidebar->getAttribute('aria-label'))->toBe('Barra lateral')
        ->and($sidebar->textContent)->toContain('Router');
});

test('from lg the sidebar has a floating button to fold it and another to unfold it', function () {
    $document = renderDock(mainWindow());
    $collapse = $document->querySelector('#dock-sidebar [data-dock-sidebar-collapse]');
    $expand = $document->querySelector('#dock-sidebar [data-dock-sidebar-expand]');

    expect($document->getElementById('dock-sidebar')->hasAttribute('data-collapsible'))->toBeTrue()
        ->and($collapse->getAttribute('aria-label'))->toBe('Plegar barra lateral')
        ->and($collapse->getAttribute('aria-expanded'))->toBe('true')
        ->and($collapse->getAttribute('aria-controls'))->toBe('dock-sidebar')
        ->and($collapse->getAttribute('x-on:click'))->toBe('collapseSidebar()')
        ->and($collapse->classList->contains('max-lg:hidden'))->toBeTrue()
        ->and($collapse->classList->contains('lg:sidebar-collapsed:hidden'))->toBeTrue()
        ->and($collapse->classList->contains('-end-4'))->toBeTrue()
        ->and($expand->getAttribute('aria-label'))->toBe('Desplegar barra lateral')
        ->and($expand->getAttribute('aria-expanded'))->toBe('false')
        ->and($expand->getAttribute('x-on:click'))->toBe('expandSidebar()')
        ->and($expand->classList->contains('max-lg:hidden'))->toBeTrue()
        ->and($expand->classList->contains('lg:not-sidebar-collapsed:hidden'))->toBeTrue()
        ->and($expand->classList->contains('-end-4'))->toBeTrue();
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
