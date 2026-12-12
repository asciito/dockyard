<div>
    <dock:modal
        wire:model="importing"
        variant="flyout"
        :title="__('Import folder')"
        :description="__('Register at once the subfolders that have a compose file.')"
    >
        <form wire:submit="import" class="space-y-6">
            <dock:field :label="__('Folder')" name="path">
                <div class="flex gap-2">
                    <dock:input
                        wire:model.live.debounce.400ms="path"
                        :placeholder="__('/Users/you/Code')"
                        mono
                        autofocus
                    />
                    <dock:button icon="folder-open" wire:click="browse">{{ __('Browse…') }}</dock:button>
                </div>
            </dock:field>

            <div wire:loading.flex wire:target="path,browse" class="items-center gap-2">
                <dock:icon name="loading" class="text-muted" />
                <dock:text size="small">{{ __('Looking for projects…') }}</dock:text>
            </div>

            @if ($scanned)
                <div wire:loading.remove wire:target="path,browse">
                    @if ($rows === [])
                        <dock:empty-state
                            icon="folder"
                            :title="__('No subfolder has a compose file')"
                            :description="__(
                                'Add the folders without a compose file one by one with “Add project”: Dockyard generates theirs.',
                            )"
                        />
                    @else
                        <dock:fieldset
                            :legend="__('Subfolders with a compose file · :chosen of :total chosen', ['chosen' => $chosenCount, 'total' => $readyCount])"
                        >
                            @foreach ($rows as $row)
                                <dock:field
                                    :label="$row['name']"
                                    :badge="$row['badge']"
                                    :description="$row['description']"
                                    layout="inline"
                                >
                                    <dock:checkbox
                                        wire:model.live="chosen"
                                        :value="$row['path']"
                                        :disabled="!$row['ready']"
                                    />
                                </dock:field>
                            @endforeach
                        </dock:fieldset>
                    @endif
                </div>
            @endif

            <div class="space-y-3">
                @if ($readyCount > 0)
                    <dock:text size="small">
                        {{ __('Dockyard will use the compose file of each one as it is, without changing it.') }}
                    </dock:text>
                @endif
                <div class="flex justify-end gap-2">
                    <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
                    <dock:button type="submit" variant="primary" :disabled="$chosenCount === 0">
                        {{ __('Import :count', ['count' => $chosenCount]) }}
                    </dock:button>
                </div>
            </div>
        </form>
    </dock:modal>
</div>
