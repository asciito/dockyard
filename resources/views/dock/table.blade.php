{{--
    A native data table named by a hidden caption. It scrolls sideways inside its wrapper when
    it does not fit; only then the wrapper is a named region in the Tab order, so the keyboard
    can scroll it. `class` and `style` go to the wrapper, the rest to the <table>.
--}}
@props([
    'label' => null,
])

@php
    $label = \App\View\Components\Dock\RequiredProp::of('A table', 'label', $label);
@endphp

<div
    {{ $attributes->only(['class', 'style'])->class('overflow-x-auto rounded-sm focus-visible:focus-ring') }}
    x-data="dockTableScroll"
    x-bind:role="scrolls ? 'region' : null"
    x-bind:aria-label="scrolls ? @js($label) : null"
    x-bind:tabindex="scrolls ? 0 : null"
>
    <table {{ $attributes->except(['class', 'style'])->class('w-full border-collapse text-body') }}>
        <caption class="sr-only">
            {{ $label }}
        </caption>
        {{ $slot }}
    </table>
</div>
