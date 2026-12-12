<?php

/*
 * The menu bar panel of the UI library: menubar-shell and its parts.
 */

use Dom\Element;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;

function menuRow(Element $menu, string $text): Element
{
    foreach ($menu->querySelectorAll('[data-dock-menu-row]') as $row) {
        if (str_contains($row->textContent, $text)) {
            return $row;
        }
    }

    throw new RuntimeException("No menu row with [{$text}].");
}

test('the menu bar panel is a menu with sections, separators and rows', function () {
    $menu = renderDock(<<<'BLADE'
        <dock:menubar-shell wire:poll.10s>
            <dock:menubar.row meta="Router activo" wire:click="openApp">Dockyard</dock:menubar.row>
            <dock:menubar.separator />
            <dock:menubar.section title="Proyectos">
                <dock:menubar.row state="running" wire:key="shop" wire:click="openUrl('https://shop.localhost')">
                    shop
                    <x-slot:actions>
                        <dock:button variant="menu" square icon="stop" label="Detener shop" wire:click="toggleProject('shop')" />
                    </x-slot:actions>
                </dock:menubar.row>
            </dock:menubar.section>
        </dock:menubar-shell>
        BLADE)->querySelector('[role="menu"]');

    $section = $menu->querySelector('[role="group"]');
    $shell = $menu->parentElement;

    expect($menu->getAttribute('aria-label'))->toBe('Dockyard')
        ->and($shell->getAttribute('x-data'))->toBe('dockMenu')
        ->and($menu->getAttribute('x-on:keydown'))->toBe('moveMenuFocus($event)')
        ->and($menu->getAttribute('x-on:focusin'))->toBe('rememberMenuItem($event)')
        ->and($shell->hasAttribute('wire:poll.10s'))->toBeTrue()
        ->and($shell->classList->contains('w-menu-width'))->toBeTrue()
        ->and($menu->querySelector('[role="separator"]'))->not->toBeNull()
        ->and($menu->ownerDocument->getElementById($section->getAttribute('aria-labelledby'))->textContent)->toBe('Proyectos')
        ->and($section->querySelectorAll('[role="menuitem"]')->length)->toBe(2);
});

test('a menu row is a menu item in the roving focus of its menu', function () {
    $menu = renderDock(<<<'BLADE'
        <dock:menubar-shell>
            <dock:menubar.row state="running" wire:key="shop" class="mt-1" wire:click="openUrl('https://shop.localhost')">shop</dock:menubar.row>
        </dock:menubar-shell>
        BLADE)->querySelector('[role="menu"]');

    $row = menuRow($menu, 'shop');
    $item = $row->querySelector('[data-dock-menu-item]');

    expect($row->getAttribute('role'))->toBe('none')
        ->and($row->getAttribute('wire:key'))->toBe('shop')
        ->and($row->classList->contains('mt-1'))->toBeTrue()
        ->and($row->classList->contains('hover:bg-accent'))->toBeTrue()
        ->and($row->classList->contains('focus-within:bg-accent'))->toBeTrue()
        ->and($item->tagName)->toBe('BUTTON')
        ->and($item->getAttribute('type'))->toBe('button')
        ->and($item->getAttribute('role'))->toBe('menuitem')
        ->and($item->getAttribute('tabindex'))->toBe('-1')
        ->and($item->getAttribute('x-bind:tabindex'))->toBe('isActiveMenuItem($el) ? 0 : -1')
        ->and($item->getAttribute('wire:click'))->toBe("openUrl('https://shop.localhost')")
        ->and($item->hasAttribute('wire:key'))->toBeFalse();
});

test('a menu row says its state in text and puts its meta after the name', function () {
    $menu = renderDock(<<<'BLADE'
        <dock:menubar-shell>
            <dock:menubar.row state="busy" meta="Iniciando…">blog</dock:menubar.row>
        </dock:menubar-shell>
        BLADE)->querySelector('[role="menu"]');

    $item = menuRow($menu, 'blog')->querySelector('[data-dock-menu-item]');
    $dot = $item->querySelector('[data-state]');

    expect($dot->getAttribute('data-state'))->toBe('busy')
        ->and($dot->getAttribute('aria-hidden'))->toBe('true')
        ->and($item->querySelector('.sr-only')->textContent)->toBe(', Trabajando')
        ->and(preg_replace('/\s+/', ' ', trim($item->textContent)))->toBe('blog, Trabajando · Iniciando…')
        ->and($item->querySelector('.ms-auto'))->toBeNull();
});

test('a menu row without a state puts its meta at the right', function () {
    $menu = renderDock(<<<'BLADE'
        <dock:menubar-shell>
            <dock:menubar.row meta="detiene todo" disabled>Salir</dock:menubar.row>
        </dock:menubar-shell>
        BLADE)->querySelector('[role="menu"]');

    $row = menuRow($menu, 'Salir');
    $item = $row->querySelector('[data-dock-menu-item]');

    expect($item->querySelector('[data-state]'))->toBeNull()
        ->and($item->textContent)->toContain('detiene todo')
        ->and($item->hasAttribute('disabled'))->toBeTrue();
});

test('the actions of a menu row are menu items that show when the row is highlighted', function () {
    $menu = renderDock(<<<'BLADE'
        <dock:menubar-shell>
            <dock:menubar.row state="stopped">
                shop
                <x-slot:actions>
                    <dock:button variant="menu" square icon="play" label="Iniciar shop" wire:click="toggleProject('shop')" />
                </x-slot:actions>
            </dock:menubar.row>
        </dock:menubar-shell>
        BLADE)->querySelector('[role="menu"]');

    $actions = menuRow($menu, 'shop')->querySelector('[data-dock-menu-actions]');
    $action = $actions->querySelector('button');

    expect($actions->getAttribute('role'))->toBe('none')
        ->and($actions->classList->contains('opacity-0'))->toBeTrue()
        ->and($actions->classList->contains('group-focus-within/menu-row:opacity-100'))->toBeTrue()
        ->and($action->getAttribute('role'))->toBe('menuitem')
        ->and($action->getAttribute('aria-label'))->toBe('Iniciar shop')
        ->and($action->hasAttribute('data-dock-menu-item'))->toBeFalse();
});

test('an unknown menu row state fails', function () {
    expect(fn () => Blade::render('<dock:menubar-shell><dock:menubar.row state="paused">shop</dock:menubar.row></dock:menubar-shell>'))
        ->toThrow(ViewException::class, 'paused');
});

test('the notice of the panel is an alert outside its menu', function () {
    $document = renderDock(<<<'BLADE'
        <dock:menubar-shell>
            <dock:menubar.row>Dockyard</dock:menubar.row>
        </dock:menubar-shell>
        BLADE);

    $notice = $document->querySelector('[role="alert"]');

    expect($notice->getAttribute('x-data'))->toBe('dockMenubarNotice')
        ->and($notice->closest('[role="menu"]'))->toBeNull()
        ->and($notice->getAttribute('data-dock-not-responding'))->toContain('Dockyard')
        ->and($document->querySelector('[role="menu"]')->contains($notice))->toBeFalse();
});
