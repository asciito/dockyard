{{--
    The main window as a whole document: the head with the appearance, the sidebar, the content
    in <main> and the toast region. `title` names the window, which the system title bar shows;
    the view's own h1 is in its page-header.

    macOS draws and drags the title bar: the page has no drag zones. The sidebar brings its own
    floating buttons and shares the state of `dockShell` on the body with them
    (resources/js/dock/shell.js). Whether the sidebar is folded is set on <html> before the first
    paint, like the appearance, so the window never draws it twice.
--}}
@props([
    'title' => null,
])

@php
    $windowTitle = filled($title) ? $title.' · Dockyard' : 'Dockyard';
@endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ $windowTitle }}</title>
    <script>
        document.documentElement.toggleAttribute(
            'data-dock-sidebar-collapsed',
            window.localStorage.getItem('dockyard.sidebar.collapsed') === 'true',
        );
    </script>
    @dockAppearance
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    {{ $attributes->class('min-h-dvh bg-canvas font-sans text-body text-ink antialiased') }}
    x-data="dockShell"
    x-bind:data-dock-sidebar-open="sidebarOpen"
>
    <a
        href="#dock-main"
        class="sr-only rounded-lg bg-surface-raised px-3 py-2 text-heading text-ink shadow-md focus:not-sr-only focus:fixed focus:start-2 focus:top-2 focus:z-(--z-popover) focus-visible:focus-ring"
    >
        {{ __('Skip to content') }}
    </a>

    <div class="flex min-h-dvh">
        {{ $sidebar ?? '' }}

        <div class="flex min-w-0 flex-1 flex-col">
            <main id="dock-main" tabindex="-1" class="flex-1 outline-none">
                <div class="mx-auto w-full max-w-content-max-width px-6 py-6 lg:px-8 lg:py-8">{{ $slot }}</div>
            </main>
        </div>
    </div>

    <dock:toast />
</body>
</html>
