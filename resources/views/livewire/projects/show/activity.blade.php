<div>
    @include('livewire.partials.poll', ['pollKey' => 'activity'])

    <dock:card>
        <dock:card.header :title="__('Activity')" :description="$description">
            @if ($operation->running)
                <x-slot:actions>
                    <dock:badge tone="accent" icon="loading">{{ __('In progress') }}</dock:badge>
                    <dock:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('confirmingCancel', true)">
                        {{ __('Cancel operation') }}
                    </dock:button>
                </x-slot:actions>
            @elseif ($operation->cancelled)
                <x-slot:actions>
                    <dock:badge tone="neutral">{{ __('Cancelled') }}</dock:badge>
                </x-slot:actions>
            @endif
        </dock:card.header>
        <dock:card.body>
            {{-- While it runs, the log follows its end (docs/diseno/patrones.md#operación-en-curso, point 3). --}}
            @if ($operation->running)
                <dock:live-log :log="$log" :label="__('Log of :name', ['name' => $project->name])" max-height="lg" />
            @else
                <dock:code
                    :code="$log ?: __('The output of starting, stopping and issuing certificates will show here.')"
                    language="log"
                    :label="__('Log of :name', ['name' => $project->name])"
                    max-height="lg"
                    scroll-to-end
                />
            @endif
        </dock:card.body>
    </dock:card>

    {{-- Cancel the running operation (docs/diseno/patrones.md#operación-en-curso, point 8). --}}
    <dock:confirm-modal
        wire:model="confirmingCancel"
        :title="__('Cancel the running operation of :name?', ['name' => $project->name])"
        :description="__('Dockyard stops “:operation” wherever it is. What it already did stays as it is: there may be containers running or half created. Afterwards you can start or stop :name again.', ['operation' => $operation->labelText(__('the operation')), 'name' => $project->name])"
        :confirm="__('Cancel operation')"
        :cancel="__('Let it finish')"
        action="cancelOperation"
    />
</div>
