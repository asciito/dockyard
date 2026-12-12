{{--
    The sidebar of the main window, inside the app-shell's `sidebar` slot, below the window bar
    down to the foot of the window. From lg it sits at the left; `collapsible` lets it fold to
    its icons (the window bar shows the buttons). Below lg it is a drawer over the content,
    opened from the window bar, which stays above it and its backdrop: it keeps the focus inside, makes the
    rest of the window inert, and closes with Escape or a click on the backdrop. It is a named
    landmark, so the brand and what sits at its foot (the router status) belong to one.
--}}
@props([
    'collapsible' => false,
])

@php
    $collapsible = filter_var($collapsible, FILTER_VALIDATE_BOOLEAN);
@endphp

<div
    class="fixed inset-0 z-(--z-sidebar) bg-backdrop lg:hidden"
    x-cloak
    x-show="sidebarOpen"
    x-transition.opacity
    x-on:click="closeSidebar()"
    aria-hidden="true"
    data-dock-sidebar-backdrop
></div>

<aside
    id="dock-sidebar"
    aria-label="{{ __('Sidebar') }}"
    {{
        $attributes->class([
            'flex w-sidebar-width shrink-0 flex-col border-e border-subtle bg-canvas',
            'max-lg:invisible max-lg:fixed max-lg:inset-y-0 max-lg:start-0 max-lg:z-(--z-sidebar) max-lg:-translate-x-full max-lg:shadow-lg',
            'max-lg:data-open:visible max-lg:data-open:translate-x-0',
            'transition-[translate,visibility] duration-(--duration-base) ease-(--ease-standard) motion-reduce:transition-none',
            'lg:sticky lg:top-0 lg:h-dvh lg:sidebar-collapsed:w-sidebar-collapsed-width',
        ])
    }}
    x-bind:data-open="sidebarOpen"
    x-trap.inert="sidebarOpen"
    x-on:keydown.escape="closeSidebar()"
    data-dock-sidebar
    @if ($collapsible) data-collapsible @endif
>
    {{-- Room for the window bar, which covers it. --}}
    <div class="h-10 shrink-0" aria-hidden="true"></div>

    <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-2 pt-3 pb-2">{{ $slot }}</div>
</aside>
