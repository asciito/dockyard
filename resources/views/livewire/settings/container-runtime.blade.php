<div>
    @include('livewire.partials.poll', ['pollKey' => 'container-runtime'])

    <dock:card>
        <dock:card.header
            :title="__('Container runtime')"
            :description="$managed
                ? __('Dockyard uses its own Colima machine.')
                : __('Dockyard uses your own Docker (Docker Desktop, OrbStack, Colima…) and does not manage it.')"
        >
            <x-slot:actions>
                <dock:button size="sm" wire:click="openModeChange" :disabled="$busy">{{ __('Change…') }}</dock:button>
                @if ($managed)
                    <dock:button size="sm" icon="arrow-path" wire:click="recheck">{{ __('Check again') }}</dock:button>
                @endif
            </x-slot:actions>
        </dock:card.header>

        @if ($managed)
            <dock:card.body>
                <dock:check-row
                    :state="$row['state']"
                    :title="__('Dockyard machine')"
                    :description="$row['description']"
                >
                    @if ($lifecycle !== null)
                        <dock:lifecycle-buttons :state="$lifecycle" size="sm" />
                    @endif
                </dock:check-row>

                @if ($failure !== null)
                    <div class="py-3">
                        <dock:operation-failure :message="$failure" live="polite" />
                    </div>
                @endif

                @if ($editable)
                    <div class="flex flex-col gap-4 py-4">
                        @include('livewire.partials.resource-fields')

                        <div class="flex flex-col gap-2">
                            <dock:text tone="ink" class="font-medium">{{ __('Shared folders') }}</dock:text>
                            <ul class="flex flex-col divide-y divide-subtle">
                                @foreach ($fixedFolders as $folder)
                                    <li
                                        wire:key="fixed-folder-{{ $loop->index }}"
                                        class="flex items-center justify-between gap-3 py-2"
                                    >
                                        <dock:text as="span" tone="ink" mono>{{ $folder }}</dock:text>
                                        <dock:text as="span" size="small">{{ __('Always') }}</dock:text>
                                    </li>
                                @endforeach

                                @foreach ($sharedFolders as $index => $folder)
                                    <li
                                        wire:key="folder-{{ $folder }}"
                                        class="flex items-center justify-between gap-3 py-2"
                                    >
                                        <dock:text as="span" tone="ink" mono>{{ $folder }}</dock:text>
                                        <dock:button
                                            size="sm"
                                            variant="ghost"
                                            wire:click="removeFolder({{ Js::from($index) }})"
                                            :aria-label="__('Remove :folder', ['folder' => $folder])"
                                            :disabled="$busy"
                                        >
                                            {{ __('Remove') }}
                                        </dock:button>
                                    </li>
                                @endforeach
                            </ul>
                            <div>
                                <dock:button size="sm" icon="plus" wire:click="addFolder" :disabled="$busy">
                                    {{ __('Add folder…') }}
                                </dock:button>
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <dock:button variant="primary" wire:click="confirmApply" :disabled="$busy || !$changed">
                                {{ __('Apply…') }}
                            </dock:button>
                        </div>
                    </div>
                @endif
            </dock:card.body>
        @elseif ($unusedMachine)
            <dock:card.body>
                <dock:check-row
                    state="missing"
                    :title="__('Dockyard machine')"
                    :description="__('It exists, but it is not used.')"
                >
                    <dock:button
                        size="sm"
                        variant="danger"
                        wire:click="$set('confirmingDelete', true)"
                        :disabled="$busy"
                    >
                        {{ __('Delete…') }}
                    </dock:button>
                </dock:check-row>

                @if ($failure !== null)
                    <div class="py-3">
                        <dock:operation-failure :message="$failure" live="polite" />
                    </div>
                @endif
            </dock:card.body>
        @elseif ($failure !== null)
            <dock:card.body>
                <div class="py-3">
                    <dock:operation-failure :message="$failure" live="polite" />
                </div>
            </dock:card.body>
        @endif
    </dock:card>

    @if ($log !== null)
        <div class="mt-3">
            <dock:live-log :log="$log" :status="$logStatus" :label="__('Dockyard machine')" />
        </div>
    @endif

    <dock:confirm-modal
        wire:model="confirmingStop"
        :title="__('Stop the Dockyard machine?')"
        :description="__(
            'The projects, the add-ons and the router stop, and then the machine. Opening Dockyard starts it again.',
        )"
        :confirm="__('Stop')"
        action="stopConfirmed"
    />

    <dock:confirm-modal
        wire:model="confirmingApply"
        variant="default"
        :title="__('Apply the changes to the machine?')"
        :description="__(
            'The machine restarts with the new values: the projects, the add-ons and the router stop and start again.',
        )"
        :confirm="__('Apply')"
        action="apply"
    />

    <dock:confirm-modal
        wire:model="confirmingDelete"
        :title="__('Delete the Dockyard machine?')"
        :description="__(
            'Its containers, images and volumes are deleted, with the data of the add-ons that lived in it. This cannot be undone.',
        )"
        :confirm="__('Delete')"
        action="deleteMachine"
    />

    <dock:modal wire:model="changingMode" size="md" :title="__('Which Docker does Dockyard use?')">
        <div class="flex flex-col gap-4">
            @include('livewire.partials.mode-cards', [
                'externalDescription' => __('Docker Desktop, OrbStack or your Colima, as it is. Dockyard only installs mkcert.'),
            ])

            @if ($leavesDocker)
                <dock:callout variant="warning">
                    {{ __('Everything running in the Docker you leave stops. Containers and volumes do not move from one Docker to the other: your projects are created again in the new one, and the add-ons’ data starts empty.') }}
                </dock:callout>
            @endif
        </div>

        <x-slot:footer>
            <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
            <dock:button variant="primary" wire:click="changeMode" :disabled="!$modeChanged">
                {{ __('Change') }}
            </dock:button>
        </x-slot:footer>
    </dock:modal>
</div>
