{{-- The Logs section: the container's logs and the log of the add-on's last operation. --}}
<dock:heading :level="3">{{ __('Container') }}</dock:heading>
<livewire:container-logs
    :addon="$model->key"
    :label="__('Logs of :name', ['name' => $model->name])"
    max-height="md"
    :key="'container-logs-'.$model->key"
/>
<div class="flex items-center justify-between gap-3">
    <dock:heading :level="3">{{ __('Activity') }}</dock:heading>
    @if ($busy)
        <div class="flex items-center gap-2">
            <dock:badge tone="accent" icon="loading">{{ __('In progress') }}</dock:badge>
            <dock:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('confirmingCancel', true)">
                {{ __('Cancel operation') }}
            </dock:button>
        </div>
    @elseif ($operation->cancelled)
        <dock:badge tone="neutral">{{ __('Cancelled') }}</dock:badge>
    @endif
</div>
<dock:code
    :code="$operationLog ?: __('The output of starting, stopping and restarting will show here.')"
    language="log"
    max-height="sm"
    scroll-to-end
/>
