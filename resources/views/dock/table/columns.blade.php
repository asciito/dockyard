{{-- The header row of a table: its dock:table.column cells. --}}
<thead {{ $attributes }}>
    <tr class="border-b border-subtle">
        {{ $slot }}
    </tr>
</thead>
