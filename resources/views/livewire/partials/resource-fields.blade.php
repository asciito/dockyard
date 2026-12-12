{{--
    The machine's resources as typed (EditsMachineResources): $limits with
    the range of each, $memoryWarning, and optionally $busy (the fields are
    disabled) and $diskOnlyGrows (the disk says it cannot shrink later).
--}}
<div class="grid gap-4 sm:grid-cols-3">
    @foreach (['cpus' => __('CPU'), 'memory' => __('Memory (GB)'), 'disk' => __('Disk (GB)')] as $field => $label)
        <dock:field
            :label="$label"
            :name="$field"
            :description="__('Between :minimum and :maximum.', ['minimum' => $limits['minimums'][$field], 'maximum' => $limits['maximums'][$field]])
            .($field === 'disk' && ($diskOnlyGrows ?? false) ? ' '.__('Later it can only grow.') : '')"
        >
            <dock:input type="number" wire:model.live.debounce.400ms="{{ $field }}" mono :disabled="$busy ?? false" />
        </dock:field>
    @endforeach
</div>

@if ($memoryWarning)
    <dock:callout variant="warning">
        {{ __('More than half the memory of this Mac: macOS and your apps will have less while the machine runs.') }}
    </dock:callout>
@endif
