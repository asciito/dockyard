{{--
    A native data table named by a hidden caption. It scrolls sideways inside its wrapper when
    it does not fit; only then the wrapper is a named region in the Tab order, so the keyboard
    can scroll it. `class` and `style` go to the wrapper, the rest to the <table>.

    The wrapper clips what leaves it, so it reaches past the table, without moving it, as far as the
    focus ring of the controls at its edges: 4 px (dock.css). In a flush card body the side padding
    of the cells already leaves that room.
--}}
@aware(['flush' => false])

@props([
    'label' => null,
])

@php
    $label = \App\View\Components\Dock\RequiredProp::of('A table', 'label', $label);
@endphp

<div
    {{
        $attributes->only(['class', 'style'])->class([
            '-mb-1 overflow-x-auto rounded-sm pb-1 focus-visible:focus-ring',
            '-mx-1 px-1' => ! $flush,
        ])
    }}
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
