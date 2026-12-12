{{-- Paragraphs and loose text. `mono` is the inline code style for paths, ports, slugs and commands. --}}
@props([
    'size' => 'body',
    'tone' => 'muted',
    'mono' => false,
    'as' => 'p',
])

@php
    $tag = match ($as) {
        'p', 'span', 'div' => $as,
        default => throw new InvalidArgumentException("Unknown text element [{$as}]. Use p, span or div."),
    };

    $sizeClass = match ($size) {
        'body' => 'text-body',
        'small' => 'text-small',
        'caption' => 'text-caption',
        default => throw new InvalidArgumentException("Unknown text size [{$size}]. Use body, small or caption."),
    };

    $toneClass = match ($tone) {
        'muted' => 'text-muted',
        'ink' => 'text-ink',
        'danger', 'success', 'warning' => \App\View\Components\Dock\Tone::from($tone)->inkClass(),
        default => throw new InvalidArgumentException("Unknown text tone [{$tone}]. Use muted, ink, danger, success or warning."),
    };

    if ($mono) {
        $sizeClass = 'font-mono text-code-inline';
    }
@endphp

<{{ $tag }} {{ $attributes->class([$sizeClass, $toneClass]) }}>{{ $slot }}</{{ $tag }}>
