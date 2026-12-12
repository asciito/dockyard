<div>
    @include('livewire.partials.poll', ['pollKey' => 'leftover-volumes'])

    <dock:card>
        <dock:card.header
            :title="__('Leftover volumes')"
            :description="__(
                'The data that add-ons and projects with a generated compose file left in Docker when they were removed without deleting it.',
            )"
        >
            <x-slot:actions>
                <dock:button size="sm" icon="arrow-path" wire:click="recheck">{{ __('Check again') }}</dock:button>
                @if ($volumes !== null && count($volumes) > 1)
                    <dock:button
                        size="sm"
                        variant="danger-ghost"
                        icon="trash"
                        wire:click="confirmRemove"
                        :disabled="$busy"
                    >
                        {{ __('Delete all…') }}
                    </dock:button>
                @endif
            </x-slot:actions>
        </dock:card.header>

        @if ($volumes === null)
            <dock:card.body>
                <dock:text>{{ __('Docker is not answering, so the volumes cannot be listed.') }}</dock:text>
            </dock:card.body>
        @elseif ($volumes === [])
            <dock:card.body>
                <dock:text>{{ __('No volumes left over.') }}</dock:text>
            </dock:card.body>
        @else
            <dock:card.body flush>
                <dock:table :label="__('Leftover volumes')">
                    <dock:table.columns>
                        <dock:table.column>{{ __('Volume') }}</dock:table.column>
                        <dock:table.column>{{ __('Left by') }}</dock:table.column>
                        <dock:table.column align="end">
                            <span class="sr-only">{{ __('Actions') }}</span></dock:table.column
                        >
                    </dock:table.columns>
                    <dock:table.rows>
                        @foreach ($rows as $volume)
                            <dock:table.row wire:key="volume-{{ $volume['name'] }}">
                                <dock:table.cell variant="strong" class="font-mono">
                                    {{ $volume['name'] }}</dock:table.cell
                                >
                                <dock:table.cell> {{ $volume['owner'] }} </dock:table.cell>
                                <dock:table.cell align="end">
                                    <dock:button
                                        size="sm"
                                        variant="danger-ghost"
                                        :disabled="$busy"
                                        :aria-label="__('Delete :volume', ['volume' => $volume['name']])"
                                        wire:click="confirmRemove({{ Js::from($volume['name']) }})"
                                        >{{ __('Delete…') }}</dock:button
                                    >
                                </dock:table.cell>
                            </dock:table.row>
                        @endforeach
                    </dock:table.rows>
                </dock:table>
            </dock:card.body>
        @endif

        @if ($failure !== null)
            <dock:card.body>
                <dock:operation-failure :message="$failure" live="polite">
                    <x-slot:actions>
                        <dock:button
                            size="sm"
                            wire:click="showOperationLog('volumes')"
                            >{{ __('View log') }}</dock:button
                        >
                    </x-slot:actions>
                </dock:operation-failure>
            </dock:card.body>
        @endif
    </dock:card>

    <dock:confirm-modal
        wire:model="confirmingRemove"
        :title="$confirmTitle"
        :description="$confirmDescription"
        :confirm="__('Delete')"
        action="remove"
    />

    @include('livewire.partials.operation-log')
</div>
