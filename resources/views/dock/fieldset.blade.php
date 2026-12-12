{{-- Related fields under one title. The legend names the group for screen readers too. --}}
@props([
    'legend' => null,
])

@php
    $legend = \App\View\Components\Dock\RequiredProp::of('A fieldset', 'legend', $legend);
@endphp

<fieldset {{ $attributes->class('min-w-0') }}>
    <legend class="mb-3 text-heading text-ink">{{ $legend }}</legend>
    <div class="flex flex-col gap-4">{{ $slot }}</div>
</fieldset>
