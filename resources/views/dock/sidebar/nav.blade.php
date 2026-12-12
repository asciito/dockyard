{{-- A named group of sidebar items: a <nav> landmark with a list. --}}
@props([
    'label' => null,
])

@php
    $label = \App\View\Components\Dock\RequiredProp::of('A sidebar nav', 'label', $label);
@endphp

<nav aria-label="{{ $label }}" {{ $attributes }}>
    <ul class="flex flex-col gap-0.5">
        {{ $slot }}
    </ul>
</nav>
