<div>
    @include('livewire.partials.poll', ['pollKey' => 'environment'])

    <dock:card>
        <dock:card.header
            :title="__('Environment')"
            :description="__('What Dockyard needs to route *.localhost to your containers.')"
        >
            <x-slot:actions>
                <dock:button size="sm" icon="arrow-path" wire:click="recheck">{{ __('Check again') }}</dock:button>
                @if ($this->environment['updatable'] !== [])
                    <dock:button size="sm" wire:click="$set('confirmingUpdate', true)" :disabled="$busy['setup']">
                        {{ __('Update tools…') }}
                    </dock:button>
                @endif
                <dock:button size="sm" variant="ghost" :href="route('onboarding')" wire:navigate>
                    {{ __('Open the assistant') }}
                </dock:button>
            </x-slot:actions>
        </dock:card.header>
        <dock:card.body>
            @foreach ($checks as $row)
                <dock:check-row
                    wire:key="environment-{{ $row['id'] }}"
                    :state="$row['state']"
                    :title="$row['title']"
                    :description="$row['explanation']"
                >
                    @foreach ($row['buttons'] as $button)
                        @include('livewire.partials.action-button', ['button' => $button, 'size' => 'sm'])
                    @endforeach
                </dock:check-row>

                @if (isset($failures[$row['id']]))
                    <div class="py-3">
                        <dock:operation-failure :message="$failures[$row['id']]" live="polite">
                            <x-slot:actions>
                                <dock:button
                                    size="sm"
                                    wire:click="showOperationLog({{ Js::from($row['id']) }})"
                                    >{{ __('View log') }}</dock:button
                                >
                            </x-slot:actions>
                        </dock:operation-failure>
                    </div>
                @endif
            @endforeach

            <dock:check-row
                :state="$router['state']"
                :title="__('Router (Caddy)')"
                :description="$router['description']"
            >
                @if ($dockerAvailable)
                    <dock:button
                        size="sm"
                        variant="ghost"
                        icon="document-text"
                        wire:click="$set('showingRouterLog', true)"
                    >
                        {{ __('Log') }}
                    </dock:button>
                    @if ($routerUp)
                        <dock:button size="sm" icon="arrow-path" wire:click="routerReload" :disabled="$routerBusy">
                            {{ __('Reload') }}
                        </dock:button>
                        <dock:button size="sm" icon="stop" wire:click="routerDown" :disabled="$routerBusy">
                            {{ __('Stop') }}
                        </dock:button>
                    @else
                        <dock:button
                            size="sm"
                            variant="primary"
                            icon="play"
                            wire:click="routerUp"
                            :disabled="$routerBusy"
                        >
                            {{ __('Start') }}
                        </dock:button>
                    @endif
                @endif
            </dock:check-row>

            @if ($routerFailure !== null)
                <div class="py-3">
                    <dock:operation-failure :message="$routerFailure" live="polite">
                        <x-slot:actions>
                            <dock:button
                                size="sm"
                                wire:click="showOperationLog('router')"
                                >{{ __('View log') }}</dock:button
                            >
                        </x-slot:actions>
                    </dock:operation-failure>
                </div>
            @endif

            <dock:check-row :state="$home['state']" :title="__('Data folder')" :description="$home['description']">
                <dock:button size="sm" icon="folder" wire:click="revealHome">{{ __('Show') }}</dock:button>
            </dock:check-row>

            @if ($setup !== null && ($setup['status'] === 'running' || $setup['status'] === 'failed'))
                <div class="flex flex-col gap-3 py-3">
                    @if ($setup['failure'] !== null)
                        <dock:operation-failure :message="$setup['failure']" live="polite" />
                    @endif

                    <dock:live-log :log="$setup['log']" :status="$setup['status']" :label="$setup['label']" />
                </div>
            @endif
        </dock:card.body>
    </dock:card>

    {{-- The router's log, read only while the panel is open. --}}
    <dock:modal
        wire:model="showingRouterLog"
        variant="flyout"
        :title="__('Router log')"
        :description="__('The last :lines lines of Caddy’s log, live while this panel is open.', ['lines' => $logLines])"
    >
        @if ($showingRouterLog)
            <livewire:container-logs
                :router="true"
                :label="__('Router log')"
                max-height="lg"
                key="container-logs-router"
            />
        @endif
    </dock:modal>

    <dock:confirm-modal
        wire:model="confirmingRotateCa"
        :title="__('Renew the certificate authority?')"
        :description="__(
            'A new local CA replaces the current one: macOS and Firefox stop trusting it, and it is deleted with every certificate it signed. The projects with HTTPS get new certificates, and macOS asks for your password to trust the new CA.',
        )"
        :confirm="__('Renew')"
        action="rotateCa"
    />

    <dock:confirm-modal
        wire:model="confirmingRemoveCa"
        :title="__('Delete the certificate authority?')"
        :description="__(
            'macOS and Firefox stop trusting the local CA, and it is deleted with every certificate it signed. Projects with HTTPS are served over HTTP until you create a new one. This cannot be undone.',
        )"
        :confirm="__('Delete')"
        action="removeCa"
    />

    <dock:confirm-modal
        wire:model="confirmingUpdate"
        variant="default"
        :title="__('Update Dockyard’s tools?')"
        :description="__('Homebrew updates :formulae. With the Dockyard machine, it may restart: what is running stops and starts again.', ['formulae' => implode(', ', $this->environment['updatable'])])"
        :confirm="__('Update')"
        action="updateTools"
    />

    @include('livewire.partials.install-plan', ['plan' => $this->environment['plan']])

    @include('livewire.partials.operation-log')
</div>
