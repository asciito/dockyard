<div class="space-y-6">
    @include('livewire.partials.poll', ['pollKey' => 'projects'])

    <dock:page-header :title="__('Projects')">
        <x-slot:description>
            {{ $description }}
        </x-slot:description>
        <x-slot:actions>
            <dock:button
                icon="arrow-down-tray"
                wire:click="$dispatchTo('projects.import', {{ Js::from($openImport) }})"
            >
                {{ __('Import folder') }}
            </dock:button>
            <dock:button
                variant="primary"
                icon="plus"
                wire:click="$dispatchTo('projects.create', {{ Js::from($openCreate) }})"
            >
                {{ __('Add project') }}
            </dock:button>
        </x-slot:actions>
    </dock:page-header>

    @unless ($dockerAvailable)
        <dock:docker-callout
            :machine="$dockerCallout['machine']"
            :starting="$dockerCallout['starting']"
            :recovering="$dockerCallout['recovering']"
            :failure="$dockerCallout['failure']"
        />
    @endunless

    {{-- Toolbar --}}
    <div class="flex flex-wrap items-center gap-3">
        <dock:input
            type="search"
            wire:model.live.debounce.200ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search project, framework or path…')"
            :aria-label="__('Search projects')"
            class="sm:max-w-72"
        />

        <dock:radio.group :label="__('Show')" variant="segmented" size="sm" wire:model.live="filter">
            <dock:radio value="all" :label="__('All · :count', ['count' => $counts['all']])" />
            <dock:radio value="running" :label="__('Running · :count', ['count' => $counts['running']])" />
            <dock:radio value="stopped" :label="__('Stopped · :count', ['count' => $counts['stopped']])" />
        </dock:radio.group>

        {{-- Bulk actions on the selected projects (patrones.md#acciones-en-grupo). --}}
        @if ($selection['slugs'] !== [])
            <div class="ms-auto flex flex-wrap items-center gap-3">
                {{-- A checked box keeps what the user clicked over its attribute: the key renders it anew when the selection changes. --}}
                <dock:field :label="__('Select all')" layout="inline" wire:key="select-all-{{ $selection['mark'] }}">
                    <dock:checkbox
                        :checked="$selection['allSelected']"
                        :indeterminate="$selection['mark'] === 'some'"
                        wire:click="$set('selected', {{ Js::from($selection['toggle']) }})"
                    />
                </dock:field>

                <dock:text size="small" aria-live="polite">
                    @if ($selection['count'] > 0)
                        {{ trans_choice('{1} :count selected|[2,*] :count selected', $selection['count']) }}
                    @endif
                </dock:text>

                @if ($selection['count'] > 0)
                    <div class="flex items-center gap-2">
                        <dock:button
                            size="sm"
                            icon="play"
                            wire:click="startSelected"
                            :disabled="!$selection['canStart']"
                        >
                            {{ __('Start') }}
                        </dock:button>
                        <dock:button
                            size="sm"
                            icon="arrow-path"
                            wire:click="restartSelected"
                            :disabled="!$selection['canStop']"
                        >
                            {{ __('Restart') }}
                        </dock:button>
                        <dock:button size="sm" icon="stop" wire:click="stopSelected" :disabled="!$selection['canStop']">
                            {{ __('Stop') }}
                        </dock:button>
                    </div>
                @endif
            </div>
        @endif
    </div>

    {{-- List --}}
    @if ($cards->isEmpty() && $pending->isEmpty())
        <dock:card>
            @if ($counts['all'] === 0)
                <dock:empty-state
                    icon="server-stack"
                    :title="__('No projects yet')"
                    :description="__(
                        'Add the folder of a project (if it has no docker-compose.yml, Dockyard generates one), or run dockyard link inside it.',
                    )"
                >
                    <dock:button
                        variant="primary"
                        icon="plus"
                        wire:click="$dispatchTo('projects.create', {{ Js::from($openCreate) }})"
                    >
                        {{ __('Add project') }}
                    </dock:button>
                </dock:empty-state>
            @else
                <dock:empty-state
                    icon="magnifying-glass"
                    :title="__('No results')"
                    :description="__('No project matches the current filter.')"
                />
            @endif
        </dock:card>
    @else
        {{-- Columns follow the width of the content, not of the window (patrones.md#lista-de-proyectos). --}}
        <div class="@container">
            <div class="grid gap-4 @2xl:grid-cols-2 @4xl:grid-cols-3 @7xl:grid-cols-4">
                {{-- Projects being added: not registered yet (patrones.md#operación-en-curso, point 10). --}}
                @foreach ($pending as $row)
                    @include('livewire.projects.index.pending-card')
                @endforeach

                @foreach ($cards as $card)
                    @include('livewire.projects.index.card')
                @endforeach
            </div>
        </div>
    @endif

    {{-- Log of a project that could not be added --}}
    @include('livewire.partials.operation-log', [
        'logTitle' => $this->pendingLogTitle(),
        'logDescription' => __('The output of adding the project.'),
    ])

    <livewire:projects.create />
    <livewire:projects.import />
</div>
