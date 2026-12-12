<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="h-full">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ $title ?? 'Dockyard' }}</title>
    @dockAppearance
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Menu bar popover. Inside the app the window uses macOS vibrancy, so the page stays transparent like a native menu; in a browser it gets a solid background. --}}
<body
    @class([
        'h-full cursor-default overflow-hidden font-sans text-small text-ink antialiased select-none',
        'bg-transparent' => config('nativephp-internal.running'),
        'bg-surface-raised' => ! config('nativephp-internal.running'),
    ])
>
    {{-- The panel is a menu, but the window is still a document: a main region and a heading name it. --}}
    <main>
        <h1 class="sr-only">{{ $title ?? 'Dockyard' }}</h1>
        {{ $slot }}
    </main>
</body>
</html>
