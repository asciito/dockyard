{{--
    Key–value pairs (ports, paths, credentials) made of detail-row, separated by lines.
    With `columns="2"` the pairs go two per row once the list is 400 px wide, each key
    above its value; a last pair left alone takes the whole row. Lines only separate
    rows, as in one column. The wrapper is the container the columns depend on.
--}}
@props([
    'columns' => 1,
])

@php
    $columns = (int) $columns;

    if (! in_array($columns, [1, 2], true)) {
        throw new InvalidArgumentException("Unknown detail list columns [{$columns}]. Use 1 or 2.");
    }
@endphp

@if ($columns === 1)
    <dl {{ $attributes->class('@container divide-y divide-subtle') }}>{{ $slot }}</dl>
@else
    <div {{ $attributes->only(['class', 'style'])->class('@container') }}>
        <dl
            {{
                $attributes->except(['class', 'style'])->class([
                    'grid gap-x-6 @min-[400px]:grid-cols-2',
                    '*:border-t *:border-subtle *:first:border-t-0 @min-[400px]:*:nth-2:border-t-0',
                    '@min-[400px]:*:last:odd:col-span-2',
                ])
            }}
        >
            {{ $slot }}
        </dl>
    </div>
@endif
