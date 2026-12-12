{{-- A titled group of rows in the menu bar panel (Proyectos, Complementos). --}}
@props([
    'title' => null,
])

@php
    $title = \App\View\Components\Dock\RequiredProp::of('A menu bar section', 'title', $title);

    $id = 'dock-menu-section-'.\Illuminate\Support\Str::slug($title);
@endphp

<div role="group" aria-labelledby="{{ $id }}" {{ $attributes->class('flex flex-col') }}>
    <div id="{{ $id }}" class="px-2.5 pt-1 pb-0.5 text-micro text-muted">{{ $title }}</div>
    {{ $slot }}
</div>
