{{--
    The sidebar of the main window, inside the app-shell's `sidebar` slot, from the top of the
    window down to its foot. From lg it sits at the left; `collapsible` lets it fold to its icons.
    Below lg it is a drawer over the content: it keeps the focus inside, makes the rest of the
    window inert, and closes with Escape or a click on the backdrop.

    It brings its own floating round buttons, on its edge and above the sticky page header. They
    go with it, so they never scroll away: below lg one opens the drawer from the top left corner
    of the window (the closed drawer sits just off it) and another closes it from its edge; from lg,
    one folds it and another unfolds it. It is a named
    landmark, so the brand and what sits at its foot (the router status) belong to one.
--}}
@props([
    'collapsible' => false,
])

@php
    $collapsible = filter_var($collapsible, FILTER_VALIDATE_BOOLEAN);

    $floatingButton = 'absolute top-3 z-(--z-sidebar) flex size-control-sm items-center justify-center rounded-full border border-subtle bg-surface-raised text-muted shadow-md transition-colors duration-(--duration-fast) hover:bg-hover hover:text-ink focus-visible:focus-ring motion-reduce:transition-none';

    $buttons = [
        [
            'label' => __('Open sidebar'),
            'icon' => 'chevron-right',
            'expanded' => 'false',
            'click' => 'openSidebar()',
            'marker' => 'data-dock-sidebar-open-button',
            'class' => '-end-10 max-lg:visible lg:hidden group-data-open/sidebar:hidden',
        ],
        [
            'label' => __('Close sidebar'),
            'icon' => 'chevron-left',
            'expanded' => 'true',
            'click' => 'closeSidebar()',
            'marker' => 'data-dock-sidebar-close-button',
            'class' => '-end-4 lg:hidden not-group-data-open/sidebar:hidden',
        ],
        [
            'label' => __('Collapse sidebar'),
            'icon' => 'chevron-left',
            'expanded' => 'true',
            'click' => 'collapseSidebar()',
            'marker' => 'data-dock-sidebar-collapse',
            'class' => '-end-4 max-lg:hidden lg:not-sidebar-collapsible:hidden lg:sidebar-collapsed:hidden',
        ],
        [
            'label' => __('Expand sidebar'),
            'icon' => 'chevron-right',
            'expanded' => 'false',
            'click' => 'expandSidebar()',
            'marker' => 'data-dock-sidebar-expand',
            'class' => '-end-4 max-lg:hidden lg:not-sidebar-collapsed:hidden',
        ],
    ];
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
            'group/sidebar flex w-sidebar-width shrink-0 flex-col border-e border-subtle bg-canvas',
            'max-lg:invisible max-lg:fixed max-lg:inset-y-0 max-lg:start-0 max-lg:z-(--z-sidebar) max-lg:-translate-x-full max-lg:shadow-lg',
            'max-lg:data-open:visible max-lg:data-open:translate-x-0',
            'transition-[translate,visibility] duration-(--duration-base) ease-(--ease-standard) motion-reduce:transition-none',
            'lg:sticky lg:top-0 lg:z-(--z-sidebar) lg:h-dvh lg:sidebar-collapsed:w-sidebar-collapsed-width',
        ])
    }}
    x-bind:data-open="sidebarOpen"
    x-trap.inert="sidebarOpen"
    x-on:keydown.escape="closeSidebar()"
    data-dock-sidebar
    @if ($collapsible) data-collapsible @endif
>
    @foreach ($buttons as $button)
        <button
            type="button"
            class="{{ $floatingButton }} {{ $button['class'] }}"
            aria-label="{{ $button['label'] }}"
            aria-controls="dock-sidebar"
            aria-expanded="{{ $button['expanded'] }}"
            x-on:click="{{ $button['click'] }}"
            {{ $button['marker'] }}
            data-dock-sidebar-button
        >
            <dock:icon :name="$button['icon']" />
            {{ \App\View\Components\Dock\Tooltip::bubble(null, $button['label'], 'right') }}
        </button>
    @endforeach

    <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-2 pt-3 pb-2">{{ $slot }}</div>
</aside>
