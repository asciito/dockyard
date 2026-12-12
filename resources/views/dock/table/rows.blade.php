{{--
    The body of a table: its dock:table.row rows, separated by lines. The last row has no
    bottom padding, so the table ends where its content does, as it starts at the headers.
--}}
<tbody {{ $attributes->class('divide-y divide-subtle [&>tr:last-child>td]:pb-0') }}>
    {{ $slot }}
</tbody>
