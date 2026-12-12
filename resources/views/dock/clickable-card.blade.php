{{--
    Clickable card: a whole tile that opens something. An <a> when it navigates (`href`),
    a <button> when it runs an action (`wire:click`). `flush` drops the padding and puts the
    content on `surface-sunken`, for a picture that fills the card.
--}}
@props([
    'href' => null,
    'flush' => false,
])

@php
    $classes = [
        'group block w-full cursor-pointer rounded-lg border border-subtle text-start transition-colors duration-(--duration-fast) motion-reduce:transition-none',
        'focus-visible:focus-ring',
        $flush ? 'relative overflow-hidden bg-surface-sunken' : 'bg-surface p-3 hover:bg-hover',
    ];
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="button" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
