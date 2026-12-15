{{--
    The header of a view, first inside the app-shell's content: breadcrumbs, the view's only
    h1, its state and actions, and optionally its tabs. It reaches the edges of the content
    padding on its own, so views never copy that padding as negative margins. It does not drag the
    window: it scrolls with the page, and a drag zone that moves would swallow the clicks of what
    scrolls under it (dock.css).

    With `sticky` it stays right below the window bar while the page scrolls, and once it leaves its place it
    gets the canvas background, a border and a shadow (resources/js/dock/page-header.js).
--}}
@props([
    'title' => null,
    'sticky' => false,
])

@php
    $title = \App\View\Components\Dock\RequiredProp::of('A page header', 'title', $title);

    $sticky = filter_var($sticky, FILTER_VALIDATE_BOOLEAN);
@endphp

<header
    {{
        $attributes->class([
            '-mx-6 -mt-6 mb-6 border-b border-transparent px-6 pt-6 lg:-mx-8 lg:-mt-8 lg:px-8 lg:pt-8',
            'pb-4' => ! isset($tabs),
            'sticky top-10 z-(--z-header) transition-[background-color,border-color,box-shadow] duration-(--duration-fast) motion-reduce:transition-none' => $sticky,
            'data-stuck:border-subtle data-stuck:bg-canvas data-stuck:shadow-xs' => $sticky,
        ])
    }}
    @if ($sticky)
        x-data="dockPageHeader"
        x-bind:data-stuck="stuck"
    @endif
    data-dock-page-header
>
    @isset($breadcrumbs)
        <div class="mb-2">{{ $breadcrumbs }}</div>
    @endisset

    <div class="flex flex-wrap items-start gap-4">
        @isset($leading)
            <div class="shrink-0">{{ $leading }}</div>
        @endisset

        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                {{-- Takes the focus when the view changes without reloading (resources/js/dock/shell.js). --}}
                <dock:heading :level="1" tabindex="-1" class="min-w-0 truncate outline-none" data-dock-page-title>
                    {{ $title }}
                </dock:heading>
                @isset($meta)
                    <div class="flex flex-wrap items-center gap-2">{{ $meta }}</div>
                @endisset
            </div>
            @isset($description)
                <div class="mt-1 text-small text-muted">{{ $description }}</div>
            @endisset
        </div>

        @isset($actions)
            <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>

    @isset($tabs)
        <div class="mt-4">{{ $tabs }}</div>
    @endisset
</header>
