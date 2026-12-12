<div>
    @include('livewire.partials.poll', ['pollKey' => 'maintenance'])

    <dock:card>
        <dock:card.header :title="__('Maintenance')" />
        <dock:card.body>
            <dock:check-row
                :state="$tearingDown ? 'warning' : 'ok'"
                :title="__('Stop all projects and add-ons')"
                :description="__(
                    'Runs docker compose down on every registered project and every add-on, and stops the router.',
                )"
            >
                <dock:button
                    size="sm"
                    variant="danger-ghost"
                    icon="power"
                    wire:click="$set('confirmingTeardown', true)"
                    :disabled="!$dockerAvailable || $tearingDown"
                >
                    {{ __('Stop all') }}
                </dock:button>
            </dock:check-row>

            @if ($failure !== null)
                <div class="py-3">
                    <dock:operation-failure :message="$failure" live="polite">
                        <x-slot:actions>
                            <dock:button
                                size="sm"
                                wire:click="showOperationLog('teardown')"
                                >{{ __('View log') }}</dock:button
                            >
                        </x-slot:actions>
                    </dock:operation-failure>
                </div>
            @endif

            <dock:check-row
                state="ok"
                :title="__('Dockyard\'s log')"
                :description="__('What Dockyard writes down when something fails unexpectedly, in :path. Useful when reporting a problem.', ['path' => $logs])"
            >
                <dock:button size="sm" icon="folder" wire:click="revealLogs">{{ __('Show') }}</dock:button>
            </dock:check-row>
        </dock:card.body>
    </dock:card>

    <dock:confirm-modal
        wire:model="confirmingTeardown"
        :title="$question"
        :description="$description"
        :confirm="__('Stop all')"
        action="teardown"
    />

    @include('livewire.partials.operation-log')
</div>
