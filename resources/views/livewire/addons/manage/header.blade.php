{{-- The panel's fixed header: the add-on's state, its actions and the sections. --}}
<div class="flex flex-wrap items-center gap-2">
    <dock:status :state="$state" :operation="$busy ? $operation->labelText() : null" />
</div>

<div class="flex flex-wrap gap-2">
    @if ($lifecycle)
        <dock:lifecycle-buttons :state="$state" size="sm" />
    @endif
    @if ($client !== null)
        <dock:tooltip
            :content="$state->isRunning() ? __('Open the connection in :client', ['client' => $client]) : __('Start the add-on to connect')"
        >
            <dock:button
                size="sm"
                icon="table-cells"
                wire:click="$dispatchTo('addons.open-in-client', {{ Js::from($openInClient) }}, { key: {{ Js::from($model->key) }} })"
                :disabled="! $state->isRunning()"
            >
                {{ $client }}
            </dock:button>
        </dock:tooltip>
    @endif
    @if ($console !== null)
        <dock:button
            size="sm"
            icon="arrow-top-right-on-square"
            wire:click="openAddonConsole({{ Js::from($model->key) }})"
            :disabled="! $state->isRunning()"
        >
            {{ $console }}
        </dock:button>
    @endif
    <dock:button
        size="sm"
        variant="danger-ghost"
        icon="trash"
        wire:click="$set('confirmingRemove', true)"
        :disabled="$busy"
    >
        {{ __('Delete') }}
    </dock:button>
</div>

{{-- The four sections of a database do not fit at 200 % zoom: they scroll sideways, with room for the focus ring. --}}
<div class="-m-1 overflow-x-auto p-1">
    <dock:tabs
        variant="segmented"
        size="sm"
        :label="__('Sections of :name', ['name' => $model->name])"
        class="w-max min-w-full"
    >
        <dock:tab name="connection" icon="key">{{ __('Connection') }}</dock:tab>
        @if ($model->type->isDatabase())
            <dock:tab name="databases" icon="circle-stack">{{ __('Databases') }}</dock:tab>
        @endif
        <dock:tab name="settings" icon="adjustments-horizontal">{{ __('Settings') }}</dock:tab>
        <dock:tab name="logs" icon="command-line">{{ __('Log') }}</dock:tab>
    </dock:tabs>
</div>
