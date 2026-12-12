{{--
    A table cell. `strong` is the cell that names the row. Cells aligned to the end hold
    figures, so their digits line up. In a flush card body, the first and last cells line up
    with the card's padding.
--}}
@aware(['density' => null, 'flush' => false])

@props([
    'align' => 'start',
    'variant' => 'default',
])

@php
    $alignClass = match ($align) {
        'start' => 'text-start',
        'end' => 'text-end tabular-nums',
        default => throw new InvalidArgumentException("Unknown table cell alignment [{$align}]. Use start or end."),
    };

    $variantClass = match ($variant) {
        'default' => 'text-muted',
        'strong' => 'font-medium text-ink',
        default => throw new InvalidArgumentException("Unknown table cell variant [{$variant}]. Use default or strong."),
    };
@endphp

<td
    {{
        $attributes->class([
            'p-3',
            \App\View\Components\Dock\Card::tableEdges($density, (bool) $flush),
            $alignClass,
            $variantClass,
        ])
    }}
>
    {{ $slot }}
</td>
