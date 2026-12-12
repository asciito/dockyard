{{-- A short status or category label. Always with text: the dot and the colour only go along with it. --}}
@props([
    'tone' => 'neutral',
    'size' => 'sm',
    'icon' => null,
    'dot' => false,
])

@php
    $tone = (is_string($tone) ? \App\View\Components\Dock\Tone::tryFrom($tone) : null) ?? throw new InvalidArgumentException("Unknown badge tone [{$tone}]. Use neutral, accent, success, warning, danger or info.");

    $sizeClass = match ($size) {
        'sm' => 'h-5',
        'md' => 'h-6',
        default => throw new InvalidArgumentException("Unknown badge size [{$size}]. Use sm or md."),
    };
@endphp

<span
    {{ $attributes->class(['inline-flex items-center gap-1 rounded-full px-2 text-caption font-medium whitespace-nowrap', $sizeClass, $tone->softClasses()]) }}
>
    @if ($dot)
        <span aria-hidden="true" class="{{ $tone->markClass() }} size-dot-sm shrink-0 rounded-full"></span>
    @endif
    @if ($icon !== null)
        <dock:icon :name="$icon" />
    @endif
    {{ $slot }}
</span>
