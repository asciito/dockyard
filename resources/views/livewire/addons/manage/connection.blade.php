<div class="space-y-5">
    <div>
        <dock:radio.group :label="__('Connect')" variant="segmented" size="sm" wire:model.live="context">
            <dock:radio value="network" icon="server-stack" :label="__('From containers')" />
            <dock:radio value="mac" icon="computer-desktop" :label="__('From your Mac')" />
        </dock:radio.group>

        <dock:text size="small" class="mt-3">
            @if ($context === 'mac')
                {{ __('For clients on your Mac (TablePlus, artisan outside Docker…). It only listens on 127.0.0.1.') }}
            @else
                {{ $reach }}
            @endif
        </dock:text>
    </div>

    @include('livewire.addons.manage.details')

    <dock:code :code="$connection->dotenv()" language="dotenv" />

    @if ($context !== 'mac' && $database === null)
        <div class="space-y-2">
            <dock:text size="small">
                {{ __('A project that is not registered in Dockyard? Connect it to the shared network:') }}
            </dock:text>
            <dock:code :code="$joinSnippet" language="yaml" />
        </div>
    @endif
</div>
