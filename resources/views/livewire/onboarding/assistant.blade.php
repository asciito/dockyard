<div
    class="mx-auto flex w-full max-w-panel-md flex-col gap-6 pb-20 lg:w-fit lg:max-w-none lg:flex-row lg:items-start lg:gap-8"
>
    @include('livewire.partials.poll', ['pollKey' => 'assistant'])

    @if ($step === 'welcome')
        {{-- Alone in the window, centred in it: nothing scrolls on the welcome. --}}
        <div class="fixed inset-0 flex items-center justify-center px-6">
            <dock:empty-state
                icon="sparkles"
                :level="1"
                :title="$title"
                :description="$explanation"
                class="max-w-panel-md"
            >
                <dock:button variant="primary" wire:click="begin">{{ __('Get started') }}</dock:button>
            </dock:empty-state>
        </div>
    @else
        <dock:stepper :steps="$steps" action="revisit" sticky class="lg:w-sidebar-width lg:shrink-0" />

        <div class="flex w-full flex-col gap-6 lg:w-panel-md">
            <div class="flex flex-col gap-2">
                <dock:heading
                    :level="1"
                    size="title"
                    tabindex="-1"
                    class="outline-none"
                    x-on:dock-assistant-step.window="
                        $nextTick(function () {
                            $el.focus({ preventScroll: true });
                        })
                    "
                >
                    {{ $title }}
                </dock:heading>

                @if ($explanation !== null)
                    <dock:text>{{ $explanation }}</dock:text>
                @endif
            </div>

            @if ($checking !== null)
                <div
                    wire:key="inspect-{{ $checking }}"
                    x-init="$wire.inspect()"
                    role="status"
                    class="flex items-center gap-2"
                >
                    <dock:icon name="loading" variant="mini" class="text-busy" />
                    <dock:text as="span" tone="ink">{{ __('Checking this Mac…') }}</dock:text>
                </div>
            @elseif ($step === 'docker')
                <div class="flex flex-col gap-4">
                    @include('livewire.partials.mode-cards')

                    @if ($found['machineDoesNotFit'] !== null)
                        <dock:callout variant="info">{{ $found['machineDoesNotFit'] }}</dock:callout>
                    @endif

                    @if ($mode === 'external' && $found['warning'] !== null)
                        <dock:callout variant="warning">{{ $found['warning'] }}</dock:callout>
                    @endif

                    @if ($mode === 'managed' && $found['installed'])
                        <dock:callout variant="warning">
                            {{ __('You will have two Docker engines at once: each one takes its memory, and if yours uses ports 80 or 443, the router cannot use them.') }}
                        </dock:callout>
                    @endif
                </div>
            @elseif ($step === 'resources')
                <div class="flex flex-col gap-4">
                    @include('livewire.partials.resource-fields', ['diskOnlyGrows' => true])
                </div>
            @elseif ($step === 'sharing')
                <dock:card>
                    <dock:card.body>
                        <dock:fieldset :legend="__('Tunnels')">
                            @foreach ($tunnelOptions as $tunnel)
                                <dock:field
                                    :label="$tunnel['name']"
                                    :description="$tunnel['description']"
                                    layout="inline"
                                    wire:key="tunnel-{{ $tunnel['value'] }}"
                                >
                                    @if ($tunnel['installed'])
                                        <dock:checkbox checked disabled />
                                    @else
                                        <dock:checkbox wire:model="tunnels" :value="$tunnel['value']" />
                                    @endif
                                </dock:field>
                            @endforeach
                        </dock:fieldset>
                    </dock:card.body>
                </dock:card>
            @elseif ($step === 'install' && $installingState !== null)
                <div class="flex flex-col gap-4">
                    @if ($installingState['running'])
                        <dock:text role="status" tone="ink">
                            {{ $installingState['step'] ?? __('Getting ready…') }}
                        </dock:text>
                    @elseif ($installingState['cancelled'])
                        <dock:callout variant="info">{{ __('The installation was cancelled') }}</dock:callout>
                    @elseif ($installingState['failure'] !== null)
                        <dock:operation-failure :message="$installingState['failure']" live="polite" />
                    @endif

                    <dock:live-log
                        :log="$installingState['log']"
                        :status="$installingState['status']"
                        :label="__('Installation')"
                    />
                </div>
            @elseif ($step === 'install' && $install !== null)
                <dock:card>
                    <dock:card.body>
                        @foreach ($install['rows'] as $row)
                            <dock:check-row
                                wire:key="install-{{ $row['id'] }}"
                                :state="$row['state']"
                                :title="$row['title']"
                                :description="$row['explanation']"
                            >
                                @if ($row['recheck'])
                                    <dock:button size="sm" icon="arrow-path" wire:click="recheckInstall">
                                        {{ __('Check again') }}
                                    </dock:button>
                                @endif
                            </dock:check-row>
                        @endforeach
                    </dock:card.body>
                </dock:card>
            @elseif ($step === 'checks' && $checks !== null)
                <dock:card>
                    <dock:card.header :title="__('Checks')">
                        <x-slot:actions>
                            <dock:button
                                size="sm"
                                icon="arrow-path"
                                wire:click="recheck"
                                >{{ __('Check again') }}</dock:button
                            >
                        </x-slot:actions>
                    </dock:card.header>
                    <dock:card.body>
                        @foreach ($checkRows as $row)
                            <dock:check-row
                                wire:key="check-{{ $row['id'] }}"
                                :state="$row['state']"
                                :title="$row['title']"
                                :description="$row['explanation']"
                            >
                                @if ($row['button'] !== null)
                                    @include('livewire.partials.action-button', ['button' => $row['button'], 'size' => 'sm'])
                                @endif
                            </dock:check-row>
                        @endforeach
                    </dock:card.body>
                </dock:card>
            @endif

            {{-- Fixed at the bottom of the window, lined up with the step: the actions do not scroll away. --}}
            <div class="fixed inset-x-0 bottom-0 z-(--z-header) border-t border-subtle bg-canvas px-6 py-3">
                <div class="mx-auto flex w-full max-w-panel-md lg:w-fit lg:max-w-none lg:gap-8">
                    <div class="hidden lg:block lg:w-sidebar-width lg:shrink-0" aria-hidden="true"></div>
                    <div class="flex w-full items-center justify-between gap-3 lg:w-panel-md">
                        <div>
                            @if ($back !== null)
                                @include('livewire.partials.action-button', ['button' => $back, 'size' => 'md'])
                            @endif
                        </div>

                        <div>
                            @if ($next !== null)
                                @include('livewire.partials.action-button', ['button' => $next, 'size' => 'md'])
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @include('livewire.partials.install-plan', ['plan' => $install['plan'] ?? []])

    <dock:confirm-modal
        wire:model="confirmingCancel"
        :title="__('Cancel the installation?')"
        :description="__('What was already installed stays. You can try again whenever you want.')"
        :confirm="__('Cancel installation')"
        :cancel="__('Let it finish')"
        action="cancelInstall"
    />
</div>
