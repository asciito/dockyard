{{-- Heading: `level` is the document structure (h1–h4), `size` how it looks. --}}
@props([
    'level' => 2,
    'size' => null,
])

@php
    $tag = match ((int) $level) {
        1 => 'h1',
        2 => 'h2',
        3 => 'h3',
        4 => 'h4',
        default => throw new InvalidArgumentException("Unknown heading level [{$level}]. Use 1 to 4."),
    };

    $size ??= match ($tag) {
        'h1' => 'display',
        'h2' => 'title',
        default => 'heading',
    };

    $sizeClass = match ($size) {
        'display' => 'text-display',
        'title' => 'text-title',
        'heading' => 'text-heading',
        default => throw new InvalidArgumentException("Unknown heading size [{$size}]. Use display, title or heading."),
    };
@endphp

<{{ $tag }} {{ $attributes->class([$sizeClass, 'text-ink']) }}>{{ $slot }}</{{ $tag }}>
