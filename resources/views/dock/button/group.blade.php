{{--
    Related secondary buttons joined together (Reiniciar | Detener). They share their
    borders, so only the outer corners are rounded; a focused button comes to the front.
--}}
@props([
    'label' => null,
])

@php
    $label = \App\View\Components\Dock\RequiredProp::of('A button group', 'label', $label);
@endphp

<div
    role="group"
    aria-label="{{ $label }}"
    {{ $attributes->class('inline-flex *:not-first:-ms-px *:not-first:rounded-s-none *:not-last:rounded-e-none *:focus-visible:z-(--z-sticky)') }}
>
    {{ $slot }}
</div>
