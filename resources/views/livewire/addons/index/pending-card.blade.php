{{-- An add-on being added, or one that could not be added until it is discarded. --}}
<dock:card wire:key="pending-{{ $row['name'] }}" class="flex flex-col">
    <dock:card.body class="flex flex-1 flex-col gap-4">
        <div class="flex items-start gap-3">
            <dock:monogram neutral :initials="$row['initials']" :label="$row['name']" decorative />
            <div class="min-w-0 flex-1">
                <dock:heading :level="2" size="heading" class="truncate">{{ $row['name'] }}</dock:heading>
            </div>
            <dock:status state="failed" :operation="$row['working']" />
        </div>

        @include('livewire.partials.pending-actions')
    </dock:card.body>
</dock:card>
