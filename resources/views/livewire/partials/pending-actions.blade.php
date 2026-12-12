{{-- Why a provisional card could not be added, with its log and «Discard» (ShowsPendingAdds) --}}
@unless ($row['busy'])
    <dock:text size="small" tone="danger">{{ $row['failure'] }}</dock:text>

    <div class="mt-auto flex items-center justify-end gap-1">
        <dock:button size="sm" icon="document-text" wire:click="showOperationLog({{ Js::from($row['key']) }})">
            {{ __('View log') }}
        </dock:button>
        <dock:button size="sm" variant="ghost" wire:click="discard({{ Js::from($row['name']) }})">
            {{ __('Discard') }}
        </dock:button>
    </div>
@endunless
