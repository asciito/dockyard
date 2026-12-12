<dock:card class="lg:col-span-2">
    <dock:card.header :title="__('Services in the compose file')" />
    <dock:card.body flush>
        <dock:table :label="__('Services in the compose file')">
            <dock:table.columns>
                <dock:table.column>{{ __('Service') }}</dock:table.column>
                <dock:table.column>{{ __('Image') }}</dock:table.column>
                <dock:table.column>{{ __('Ports') }}</dock:table.column>
                <dock:table.column>{{ __('Networks') }}</dock:table.column>
            </dock:table.columns>
            <dock:table.rows>
                @foreach ($report->services as $service => $definition)
                    <dock:table.row wire:key="compose-{{ $service }}">
                        <dock:table.cell variant="strong">
                            {{ $service }}
                            @if ($service === $project->webService?->name)
                                <dock:badge tone="accent" class="ms-1">{{ __('web') }}</dock:badge>
                            @endif
                            @if ($definition['label_host'] ?? null)
                                <dock:badge tone="accent" class="ms-1">{{ $definition['label_host'] }}</dock:badge>
                            @endif
                        </dock:table.cell>
                        <dock:table.cell class="font-mono text-code-inline">
                            {{ $definition['image'] ?? '—' }}
                        </dock:table.cell>
                        <dock:table.cell class="font-mono text-code-inline">
                            {{ implode(', ', $definition['ports']) ?: '—' }}
                        </dock:table.cell>
                        <dock:table.cell class="font-mono text-code-inline">
                            {{ implode(', ', $definition['networks']) ?: 'default' }}
                        </dock:table.cell>
                    </dock:table.row>
                @endforeach
            </dock:table.rows>
        </dock:table>
    </dock:card.body>
</dock:card>
