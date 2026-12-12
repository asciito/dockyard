{{--
    Link: an <a> when it navigates (`href`), a <button> when it runs an action (`wire:click`).
    `default` is always underlined, so it stands out from the text by more than its colour.
    `inherit` keeps the colour of the text around it, for a name that is a link (a card's title).
--}}
@props([
    'variant' => 'default',
    'href' => null,
    'external' => false,
])

@php
    $variantClasses = match ($variant) {
        'default' => 'text-accent-ink underline underline-offset-2 hover:decoration-2',
        'subtle' => 'text-muted hover:text-ink',
        'inherit' => '',
        default => throw new InvalidArgumentException("Unknown link variant [{$variant}]. Use default, subtle or inherit."),
    };

    $classes = [
        'cursor-pointer rounded-sm transition-colors duration-(--duration-fast) motion-reduce:transition-none',
        'focus-visible:focus-ring',
        $variantClasses,
    ];
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        {{ $slot }}
        @if ($external)
            <dock:icon name="arrow-top-right-on-square" class="inline-block align-middle" />
            <span class="sr-only">{{ __('(opens outside Dockyard)') }}</span>
        @endif
    </a>
@else
    <button type="button" {{ $attributes->class($classes) }}>
        {{ $slot }}
        @if ($external)
            <dock:icon name="arrow-top-right-on-square" class="inline-block align-middle" />
            <span class="sr-only">{{ __('(opens outside Dockyard)') }}</span>
        @endif
    </button>
@endif
