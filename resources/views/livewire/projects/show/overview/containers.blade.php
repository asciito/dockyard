<dock:card>
    <dock:card.header
        :title="__('Containers')"
        :description="__('Name in Compose: :name', ['name' => $project->composeProjectName()])"
    />
    @if ($containers === [])
        <dock:card.body>
            <dock:text>{{ __('There are no containers. Start the project to create them.') }}</dock:text>
        </dock:card.body>
    @else
        <dock:card.body flush>
            <dock:table :label="__('Containers')">
                <dock:table.columns>
                    <dock:table.column>{{ __('Service') }}</dock:table.column>
                    <dock:table.column>{{ __('Image') }}</dock:table.column>
                    <dock:table.column align="end">{{ __('Status') }}</dock:table.column>
                    @if ($lifecycle)
                        <dock:table.column align="end">
                            <span class="sr-only">{{ __('Actions') }}</span></dock:table.column
                        >
                    @endif
                </dock:table.columns>
                <dock:table.rows>
                    @foreach ($containers as $container)
                        <dock:table.row wire:key="container-{{ $container['id'] }}">
                            <dock:table.cell variant="strong">
                                <div class="flex items-center gap-2">
                                    <dock:state-dot :state="$container['dot']" :label="$container['word']" />
                                    {{ $container['service'] }}
                                    @if ($container['service'] === $project->webService?->name)
                                        <dock:badge tone="accent">{{ __('web') }}</dock:badge>
                                    @endif
                                </div>
                            </dock:table.cell>
                            <dock:table.cell class="max-w-56 truncate font-mono text-code-inline">
                                {{ $container['image'] }}
                            </dock:table.cell>
                            <dock:table.cell align="end" class="text-small">
                                {{ $container['status'] }}
                            </dock:table.cell>
                            @if ($lifecycle)
                                <dock:table.cell align="end">
                                    @if ($container['service'] !== null)
                                        <dock:lifecycle-buttons
                                            :state="$container['dot']"
                                            compact
                                            :name="$container['service']"
                                            :target="$container['service']"
                                            :disabled="$working"
                                            :running="$container['running']"
                                            class="justify-end"
                                        />
                                    @endif
                                </dock:table.cell>
                            @endif
                        </dock:table.row>
                    @endforeach
                </dock:table.rows>
            </dock:table>
        </dock:card.body>
    @endif
</dock:card>
