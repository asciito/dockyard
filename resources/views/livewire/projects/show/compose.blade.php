<div>
    @include('livewire.partials.poll', ['pollKey' => 'compose'])

    <div class="grid items-start gap-6 lg:grid-cols-2">
        @include('livewire.projects.show.compose.validation')

        <dock:card>
            <dock:card.header :title="__('Dockyard override')">
                <dock:text size="small"> {{ $overrideDescription }} </dock:text>
            </dock:card.header>
            <dock:card.body>
                <dock:code
                    :code="$dockyardOverride ?? __('It is generated when the project is added or started.')"
                    :language="$dockyardOverride ? 'yaml' : 'text'"
                />
            </dock:card.body>
        </dock:card>

        <dock:card class="lg:col-span-2">
            <dock:card.header
                :title="__('Custom override')"
                :description="__('Extra variables, volumes or services in :path. It is applied last, on top of the Dockyard override. Restart the project to apply it.', ['path' => $customOverridePath])"
            >
                <x-slot:actions>
                    <dock:badge :tone="$overrideStatus['tone']">{{ $overrideStatus['label'] }}</dock:badge>
                    <dock:button size="sm" icon="code-bracket" wire:click="editOverride">
                        {{ __('Open in the editor') }}
                    </dock:button>
                </x-slot:actions>
            </dock:card.header>
            @if ($override['contents'] !== null)
                <dock:card.body>
                    <dock:code :code="$override['contents']" />
                </dock:card.body>
            @endif
        </dock:card>

        @if ($generated)
            <dock:card class="lg:col-span-2">
                <form wire:submit="saveCompose">
                    <dock:card.header
                        :title="__('Generated compose file')"
                        :description="__('It lives in :path and runs with the project folder as its directory. To add or change services from your folder, write a :file there.', ['path' => $generatedComposePath, 'file' => 'compose.dockyard.yml'])"
                    />
                    <dock:card.body>
                        <dock:textarea
                            wire:model="compose"
                            rows="18"
                            spellcheck="false"
                            mono
                            :aria-label="__('Generated compose file')"
                        />
                    </dock:card.body>
                    <dock:card.footer>
                        <dock:button
                            size="sm"
                            variant="ghost"
                            wire:click="loadCompose"
                            >{{ __('Discard changes') }}</dock:button
                        >
                        <dock:button
                            size="sm"
                            type="submit"
                            variant="primary"
                            :disabled="$busy"
                            >{{ __('Save compose file') }}</dock:button
                        >
                    </dock:card.footer>
                </form>
            </dock:card>
        @endif

        @include('livewire.projects.show.compose.services')
    </div>
</div>
