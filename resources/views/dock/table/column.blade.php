{{-- A column header. In a flush card body, the first and last line up with the card's padding. --}}
@aware(['density' => null, 'flush' => false])

@props([
    'align' => 'start',
])

@php
    $alignClass = match ($align) {
        'start' => 'text-start',
        'end' => 'text-end',
        default => throw new InvalidArgumentException("Unknown table column alignment [{$align}]. Use start or end."),
    };
@endphp

<th
    scope="col"
    {{
        $attributes->class([
            'px-3 pb-3 text-caption font-medium whitespace-nowrap text-muted',
            \App\View\Components\Dock\Card::tableEdges($density, (bool) $flush),
            $alignClass,
        ])
    }}
>
    {{ $slot }}
</th>
