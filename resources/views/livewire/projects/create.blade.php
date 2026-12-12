<div>
    <dock:modal
        wire:model="adding"
        variant="flyout"
        :title="__('Add project')"
        :description="__('The folder name becomes the subdomain.')"
    >
        <form wire:submit="link" class="space-y-6">
            <dock:field :label="__('Project folder')" name="path">
                <div class="flex gap-2">
                    <dock:input
                        wire:model.live.debounce.400ms="path"
                        :placeholder="__('/Users/you/Code/my-project')"
                        mono
                        autofocus
                    />
                    <dock:button icon="folder-open" wire:click="browse">{{ __('Browse…') }}</dock:button>
                </div>
            </dock:field>

            <dock:field
                :label="__('Name')"
                :badge="__('Optional')"
                :description="__('By default, the folder name.')"
                name="name"
            >
                <dock:input.group>
                    <dock:input wire:model.live.debounce.400ms="name" :placeholder="$namePlaceholder" mono />
                    <dock:input.group.suffix>.localhost</dock:input.group.suffix>
                </dock:input.group>
            </dock:field>

            <div wire:loading.flex wire:target="path,name,browse" class="items-center gap-2">
                <dock:icon name="loading" class="text-muted" />
                <dock:text size="small">{{ __('Analyzing project…') }}</dock:text>
            </div>

            @if ($preview)
                <div wire:loading.remove wire:target="path,name,browse" class="space-y-3">
                    @include('livewire.projects.create.preview')
                </div>
            @endif

            <div class="flex justify-end gap-2">
                <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
                <dock:button type="submit" variant="primary" icon="plus" :disabled="$blocked">
                    {{ __('Add project') }}
                </dock:button>
            </div>
        </form>
    </dock:modal>

    {{-- Confirm registering a folder with its own compose file --}}
    <dock:confirm-modal
        wire:model="confirmingCompose"
        variant="default"
        :title="$confirmTitle"
        :description="$confirmDescription"
        :confirm="__('Add')"
        action="link(true)"
    />
</div>
