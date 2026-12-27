{{--
    The header of a view, first inside the app-shell's content: breadcrumbs, the view's only
    h1, its state and actions, and optionally its tabs. It reaches the edges of the content
    padding on its own, so views never copy that padding as negative margins. Below lg, in a window
    with a sidebar, it leaves room on the left for the sidebar's floating button.

    With `sticky` it stays at the top of the window while the page scrolls, and once it leaves its place it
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
            '-mx-6 -mt-6 mb-6 border-b border-transparent px-6 pt-6 max-lg:with-sidebar:ps-12 lg:-mx-8 lg:-mt-8 lg:px-8 lg:pt-8',
            'pb-4' => ! isset($tabs),
            'sticky top-0 z-(--z-header) transition-[background-color,border-color,box-shadow] duration-(--duration-fast) motion-reduce:transition-none' => $sticky,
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

    {{-- When the actions leave no room for the title, they go under it instead of squeezing it. --}}
    <div class="flex flex-wrap items-start gap-4">
        <div class="flex min-w-0 flex-1 basis-64 items-start gap-4">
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
                        <div class="flex min-w-0 flex-wrap items-center gap-2">{{ $meta }}</div>
                    @endisset
                </div>
                @isset($description)
                    <div class="mt-1 text-small text-muted">{{ $description }}</div>
                @endisset
            </div>
        </div>

        @isset($actions)
            <div class="flex max-w-full shrink-0 flex-wrap items-center gap-2" data-dock-page-actions>
                {{ $actions }}
            </div>
        @endisset
    </div>

    @isset($tabs)
        <div class="mt-4">{{ $tabs }}</div>
    @endisset
</header>
