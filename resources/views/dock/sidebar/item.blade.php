{{--
    One section of the window in the sidebar. `current` marks the section on screen. Folded,
    the text stays for assistive technology and shows in a tooltip on hover or focus.
    `class` and `style` go to the list item, the rest (wire:navigate) to the link.
--}}
@props([
    'href' => null,
    'icon' => null,
    'current' => false,
])

@php
    $href = \App\View\Components\Dock\RequiredProp::of('A sidebar item', 'href', $href);
    $icon = \App\View\Components\Dock\RequiredProp::of('A sidebar item', 'icon', $icon);

    $current = filter_var($current, FILTER_VALIDATE_BOOLEAN);
    $text = \App\View\Components\Dock\SlotText::of($slot);
@endphp

<li {{ $attributes->only(['class', 'style']) }}>
    <a
        href="{{ $href }}"
        @if ($current) aria-current="page" @endif
        {{
            $attributes->except(['class', 'style'])->class([
                'flex h-control-sm items-center gap-2 rounded-lg px-2.5 text-body',
                'transition-colors duration-(--duration-fast) motion-reduce:transition-none',
                'focus-visible:focus-ring',
                'bg-accent-soft text-accent-ink' => $current,
                'text-ink hover:bg-hover' => ! $current,
            ])
        }}
    >
        <dock:icon :name="$icon" variant="mini" />
        <span class="truncate lg:sidebar-collapsed:sr-only">{{ $slot }}</span>
        {{ \App\View\Components\Dock\Tooltip::bubble(null, $text, 'right', 'hidden lg:sidebar-collapsed:open:block') }}
    </a>
</li>
