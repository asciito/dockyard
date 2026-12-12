{{-- A project being added: not registered yet, so no page to open (patrones.md#operación-en-curso, point 10). --}}
<dock:card wire:key="pending-{{ $row['name'] }}" class="flex flex-col overflow-hidden">
    <div class="grid aspect-thumbnail place-items-center border-b border-subtle bg-surface-sunken">
        <dock:monogram size="lg" neutral :initials="$row['initials']" :label="$row['name']" decorative />
    </div>

    <dock:card.body class="flex flex-1 flex-col gap-4">
        <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <dock:heading :level="2" size="heading" class="truncate">{{ $row['name'] }}</dock:heading>
                <dock:text size="small" mono class="truncate">{{ $row['domain'] }}</dock:text>
            </div>
            <dock:status state="failed" :operation="$row['working']" />
        </div>

        @include('livewire.partials.pending-actions')
    </dock:card.body>
</dock:card>
