{{--
    The main window as a whole document: the head with the appearance, the window bar, the
    sidebar, the content in <main> and the toast region. `title` names the window and the
    window bar; the view's own h1 is in its page-header.

    The window bar spans the whole width and is always visible: the sidebar and the content
    start below it, so the macOS buttons never fall on the folded sidebar. Its buttons and the
    sidebar share the state of `dockShell` on the body (resources/js/dock/shell.js): below lg
    one opens the drawer, from lg the other two fold and unfold the sidebar. Whether the
    sidebar is folded is set on <html> before the first paint, like the appearance, so the
    window never draws it twice.
--}}
@props([
    'title' => null,
])

@php
    $windowTitle = filled($title) ? $title.' · Dockyard' : 'Dockyard';
    $windowBar = 'fixed inset-x-0 top-0 z-(--z-titlebar) flex h-10 items-center gap-2 border-b border-subtle bg-canvas ps-20 pe-4 app-drag';
@endphp

<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="scroll-pt-10">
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

    @isset($sidebar)
        <header class="{{ $windowBar }}" data-dock-titlebar>
            <dock:button
                variant="ghost"
                size="sm"
                square
                icon="bars-2"
                :label="__('Open sidebar')"
                aria-controls="dock-sidebar"
                aria-expanded="false"
                class="lg:hidden"
                x-bind:aria-expanded="sidebarOpen ? 'true' : 'false'"
                x-on:click="toggleSidebar()"
            />
            <dock:button
                variant="ghost"
                size="sm"
                square
                icon="chevron-double-left"
                :label="__('Collapse sidebar')"
                aria-controls="dock-sidebar"
                aria-expanded="true"
                class="max-lg:hidden lg:not-sidebar-collapsible:hidden lg:sidebar-collapsed:hidden"
                x-on:click="collapseSidebar()"
                data-dock-sidebar-collapse
            />
            <dock:button
                variant="ghost"
                size="sm"
                square
                icon="chevron-double-right"
                :label="__('Expand sidebar')"
                aria-controls="dock-sidebar"
                aria-expanded="false"
                class="max-lg:hidden lg:not-sidebar-collapsed:hidden"
                x-on:click="expandSidebar()"
                data-dock-sidebar-expand
            />
            <span class="truncate text-heading text-ink">{{ $title ?? 'Dockyard' }}</span>
        </header>
    @else
        {{-- Without a sidebar the window bar is empty: it drags the window and leaves room for the macOS buttons. --}}
        <div class="{{ $windowBar }}" aria-hidden="true" data-dock-titlebar></div>
    @endisset

    <div class="flex min-h-dvh">
        {{ $sidebar ?? '' }}

        <div class="flex min-w-0 flex-1 flex-col">
            {{-- Room for the window bar. --}}
            <div class="h-10 shrink-0" aria-hidden="true"></div>

            <main id="dock-main" tabindex="-1" class="flex-1 outline-none">
                <div class="mx-auto w-full max-w-content-max-width px-6 py-6 lg:px-8 lg:py-8">{{ $slot }}</div>
            </main>
        </div>
    </div>

    <dock:toast />
</body>
</html>
