<div class="space-y-6">
    @include('livewire.partials.poll', ['pollKey' => 'services'])

    <dock:card>
        <dock:card.header
            :title="__('Services')"
            :description="__(
                'What you choose here wins over the dockyard.* labels of the compose file and over what Dockyard detects. The compose file is not touched.',
            )"
        />
        <dock:card.body flush>
            <dock:table :label="__('Services')">
                <dock:table.columns>
                    <dock:table.column>{{ __('Service') }}</dock:table.column>
                    <dock:table.column>{{ __('Address') }}</dock:table.column>
                    <dock:table.column align="end">{{ __('Port') }}</dock:table.column>
                    <dock:table.column>{{ __('Source') }}</dock:table.column>
                    <dock:table.column align="end"><span class="sr-only">{{ __('Actions') }}</span></dock:table.column>
                </dock:table.columns>
                <dock:table.rows>
                    @foreach ($rows as $row)
                        <dock:table.row wire:key="service-{{ $row['name'] }}">
                            <dock:table.cell variant="strong" class="font-mono">{{ $row['name'] }}</dock:table.cell>
                            <dock:table.cell>
                                @if (! $row['in_compose'])
                                    <dock:badge tone="warning">{{ __('No longer in the compose file') }}</dock:badge>
                                @else
                                    <div class="flex flex-col items-start gap-1">
                                        <span class="font-mono">
                                            @if ($row['is_web'])
                                                {{ $project->domain() }}
                                            @elseif ($row['host'] !== null)
                                                {{ $row['host'].'.'.$project->domain() }}
                                            @else
                                                —
                                            @endif
                                        </span>
                                        @if ($row['is_vite'])
                                            <dock:badge tone="info">{{ __('Vite') }}</dock:badge>
                                        @endif
                                    </div>
                                @endif
                            </dock:table.cell>
                            <dock:table.cell align="end" class="font-mono">
                                {{ $row['in_compose'] && ($row['is_web'] || $row['host'] !== null) ? $row['port'] : '—' }}
                            </dock:table.cell>
                            <dock:table.cell>
                                <dock:badge :tone="$row['source']['tone']">{{ $row['source']['label'] }}</dock:badge>
                            </dock:table.cell>
                            <dock:table.cell align="end">
                                @if ($row['in_compose'])
                                    <dock:button
                                        size="sm"
                                        variant="ghost"
                                        :disabled="$busy"
                                        :aria-label="__('Configure :service', ['service' => $row['name']])"
                                        wire:click="edit({{ Js::from($row['name']) }})"
                                        >{{ __('Configure') }}</dock:button
                                    >
                                @else
                                    <dock:button
                                        size="sm"
                                        variant="ghost"
                                        :disabled="$busy"
                                        :aria-label="__('Forget :service', ['service' => $row['name']])"
                                        wire:click="useCompose({{ Js::from($row['name']) }})"
                                        >{{ __('Forget') }}</dock:button
                                    >
                                @endif
                            </dock:table.cell>
                        </dock:table.row>
                    @endforeach
                </dock:table.rows>
            </dock:table>
        </dock:card.body>
    </dock:card>

    @if ($hostPorts['clashes'] !== [] || $hostPorts['choices'] !== [])
        <dock:card>
            <dock:card.header
                :title="__('Host ports')"
                :description="__('Two projects cannot publish the same port of this Mac at once.')"
            />
            <dock:card.body>
                @foreach ($hostPorts['clashes'] as $clash)
                    <dock:check-row
                        wire:key="clash-{{ $clash['service'] }}-{{ $clash['port'] }}"
                        state="warning"
                        :title="__(':port in :service', ['port' => $clash['published'], 'service' => $clash['service']])"
                        :description="__(':others also publishes it.', ['others' => implode(', ', array_column($clash['others'], 'name'))])"
                    >
                        <dock:button
                            size="sm"
                            :disabled="$busy"
                            wire:click="publishPort({{ Js::from($clash['service']) }}, {{ Js::from($clash['port']) }}, {{ Js::from($clash['suggestion']) }})"
                            >{{ __('Use :port', ['port' => $clash['suggestion']]) }}</dock:button
                        >
                        <dock:button
                            size="sm"
                            variant="ghost"
                            :disabled="$busy"
                            wire:click="publishPort({{ Js::from($clash['service']) }}, {{ Js::from($clash['port']) }}, null)"
                            >{{ __('Stop publishing') }}</dock:button
                        >
                    </dock:check-row>
                @endforeach
                @foreach ($hostPorts['choices'] as $choice)
                    <dock:check-row
                        wire:key="choice-{{ $choice['service'] }}-{{ $choice['port'] }}"
                        state="ok"
                        :title="$choice['to'] === null
                            ? __(':port in :service: not published', ['port' => $choice['port'], 'service' => $choice['service']])
                            : __(':port in :service → :to', ['port' => $choice['port'], 'service' => $choice['service'], 'to' => $choice['to']])"
                        :description="__(
                            'Applied in the override when the project starts; the compose file does not change.',
                        )"
                    >
                        <dock:button
                            size="sm"
                            variant="ghost"
                            :disabled="$busy"
                            wire:click="publishPort({{ Js::from($choice['service']) }}, {{ Js::from($choice['port']) }}, {{ Js::from($choice['port']) }})"
                            >{{ __('Undo') }}</dock:button
                        >
                    </dock:check-row>
                @endforeach
            </dock:card.body>
        </dock:card>
    @endif

    <dock:modal
        wire:model="configuring"
        :title="__('Configure :service', ['service' => $editing ?? ''])"
        :description="__(
            'Change how the router reaches this service. It is applied when you save, without touching the compose file.',
        )"
    >
        @if ($editingRow !== null)
            <form wire:submit="save" class="space-y-4">
                @if ($editingRow['network_mode'] !== null)
                    <dock:callout variant="warning">
                        {{ __('It uses network_mode: :mode, so it cannot join the shared network: it cannot be the web service nor have a subdomain.', ['mode' => $editingRow['network_mode']]) }}
                    </dock:callout>
                @endif
                <dock:field
                    :label="__('Web service')"
                    :description="__('The domain of the project (:domain) points at this service.', ['domain' => $project->domain()])"
                    layout="inline"
                >
                    <dock:checkbox
                        wire:model.live="web"
                        :disabled="$editingRow['is_web'] || $editingRow['network_mode'] !== null"
                    />
                </dock:field>
                <dock:field :label="__('Subdomain')" :badge="__('Optional')" name="host">
                    <dock:input.group>
                        <dock:input wire:model="host" mono :disabled="$web || $editingRow['network_mode'] !== null" />
                        <dock:input.group.suffix>.{{ $project->domain() }}</dock:input.group.suffix>
                    </dock:input.group>
                </dock:field>
                <dock:field :label="__('Port')" :description="__('The container port the router reaches.')" name="port">
                    <dock:input wire:model="port" type="number" min="1" max="65535" mono />
                </dock:field>
                <dock:field
                    :label="__('Vite server')"
                    :description="__(
                        'Dockyard gives it the certificate of the site and reaches it for the thumbnails.',
                    )"
                    layout="inline"
                >
                    <dock:checkbox wire:model="vite" />
                </dock:field>
            </form>
        @endif
        <x-slot:footer>
            @if ($editingRow !== null && $editingRow['source']['user'])
                <dock:button variant="ghost" class="me-auto" wire:click="useCompose({{ Js::from($editing) }})">
                    {{ __('Back to the compose file') }}
                </dock:button>
            @endif
            <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
            <dock:button variant="primary" wire:click="save">{{ __('Save') }}</dock:button>
        </x-slot:footer>
    </dock:modal>
</div>
