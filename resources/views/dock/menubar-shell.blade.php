{{--
    The menu bar panel: a menu of compact rows, as the root of the panel's Livewire component.
    ↑ and ↓ move between rows, Home and End go to the ends, → enters a row's actions and ←
    leaves them (resources/js/dock/menu.js). It tells the Livewire component its height through
    `fit(height)`, so the menu bar window follows the content. Above the menu, outside it, a
    `menubar.notice` shows a failure or a warning in place of a toast.
--}}
<div
    {{ $attributes->class('flex w-menu-width flex-col gap-1 p-1.5 text-small text-ink') }}
    x-data="dockMenu"
    data-dock-menu
>
    <dock:menubar.notice />

    <div
        role="menu"
        aria-label="Dockyard"
        class="flex flex-col"
        x-on:keydown="moveMenuFocus($event)"
        x-on:focusin="rememberMenuItem($event)"
    >
        {{ $slot }}
    </div>
</div>
