{{--
    The top of the sidebar: the small logo and «Dockyard», linking to `href`. The whale is
    centred on the column of the navigation icons and the name starts where their text does.
    Folded, only the logo is left. The buttons that fold the sidebar float on its edge
    (dock/sidebar.blade.php).
--}}
@props([
    'href' => null,
])

@php
    $href = \App\View\Components\Dock\RequiredProp::of('A sidebar brand', 'href', $href);
@endphp

<div {{ $attributes->only(['class', 'style'])->class('flex items-center') }}>
    <a
        href="{{ $href }}"
        {{
            $attributes->except(['class', 'style'])->class([
                'flex h-control-sm min-w-0 flex-1 items-center gap-1 rounded-lg px-1.5',
                'focus-visible:focus-ring',
                'lg:sidebar-collapsed:flex-none',
            ])
        }}
    >
        {{ \App\View\Logo::small('h-auto w-7 shrink-0') }}
        <span class="truncate text-heading text-ink lg:sidebar-collapsed:sr-only">Dockyard</span>
    </a>
</div>
