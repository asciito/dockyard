{{-- Overlays --}}
<section id="superposiciones" aria-labelledby="superposiciones-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="superposiciones-titulo">{{ __('Overlays') }}</dock:heading>

    <div class="flex flex-wrap items-center gap-3">
        <dock:button wire:click="$set('showDialog', true)" data-test="open-dialog">{{ __('Open dialog') }}</dock:button>
        <dock:button wire:click="$set('showFlyout', true)">{{ __('Open side panel') }}</dock:button>
        <dock:button wire:click="$set('showCover', true)">{{ __('Open the launch layer') }}</dock:button>
        <dock:button variant="danger-ghost" icon="trash" wire:click="$set('confirmingRemove', true)">
            {{ __('Delete :name', ['name' => 'shop']) }}
        </dock:button>
        <dock:tooltip :content="$siteBadge->hint">
            <dock:badge :tone="$siteBadge->tone" :icon="$siteBadge->icon">{{ $siteBadge->label }}</dock:badge>
        </dock:tooltip>
        <dock:tooltip :content="__('Opens in the browser')" position="bottom">
            <dock:button square icon="globe-alt" :label="__('Open site')" />
        </dock:tooltip>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        @foreach (['success', 'info', 'warning', 'danger'] as $variant)
            <dock:button
                size="sm"
                wire:click="toast({{ Js::from($variant) }})"
                >{{ __('Notification :variant', ['variant' => $variant]) }}</dock:button
            >
        @endforeach
    </div>

    <dock:text
        size="small"
        >{{ trans_choice('{1} Removed :count time.|[0,*] Removed :count times.', $removed) }}</dock:text
    >

    <dock:modal
        wire:model="showDialog"
        :title="__('Rename :name', ['name' => 'shop'])"
        :description="__('The domain changes with the name.')"
    >
        <dock:field :label="__('New name')">
            <dock:input wire:model="name" mono />
        </dock:field>
        <x-slot:footer>
            <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
            <dock:button variant="primary" x-on:click="close()">{{ __('Rename') }}</dock:button>
        </x-slot:footer>
    </dock:modal>

    {{-- Like the launch layer (patrones.md#arranque): never dismissible, so it has its own way out. --}}
    <dock:modal wire:model="showCover" variant="cover" :title="__('Starting Dockyard')">
        <dock:text>{{ __('Waiting for Docker…') }}</dock:text>
        <x-slot:footer>
            <dock:button
                variant="ghost"
                x-on:click="close()"
                autofocus
                >{{ __('Continue without Docker') }}</dock:button
            >
        </x-slot:footer>
    </dock:modal>

    {{-- Like the add-on panel: the tabs only exist while the flyout is open. --}}
    <dock:tab.group wire:model.live="flyoutTab">
        <dock:modal wire:model="showFlyout" variant="flyout" :title="__('New add-on')">
            @if ($showFlyout)
                <x-slot:header>
                    <dock:tabs variant="segmented" size="sm" :label="__('Add-on sections')">
                        <dock:tab name="type">{{ __('Type') }}</dock:tab>
                        <dock:tab name="version">{{ __('Version') }}</dock:tab>
                    </dock:tabs>
                </x-slot:header>
                <dock:tab.panel name="type">
                    <dock:text>{{ __('Choose the type.') }}</dock:text>
                </dock:tab.panel>
                <dock:tab.panel name="version">
                    <dock:text>{{ __('Choose its version.') }}</dock:text>
                </dock:tab.panel>
            @endif
        </dock:modal>
    </dock:tab.group>

    <dock:confirm-modal
        wire:model="confirmingRemove"
        :title="__('Remove :name from Dockyard?', ['name' => 'shop'])"
        :description="__('Its containers stop and its site and certificate are deleted. The folder is not touched.')"
        :confirm="__('Remove')"
        action="remove"
    />
</section>
