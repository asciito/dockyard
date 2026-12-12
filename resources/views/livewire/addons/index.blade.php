<div class="space-y-6">
    @include('livewire.partials.poll', ['pollKey' => 'addons'])

    <dock:page-header :title="__('Add-ons')">
        <x-slot:description>
            {{ $description }}
        </x-slot:description>
        <x-slot:actions>
            <dock:button
                variant="primary"
                icon="plus"
                wire:click="$dispatchTo('addons.create', {{ Js::from($openCreate) }})"
            >
                {{ __('Add add-on') }}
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

    @if ($cards->isEmpty() && $pending->isEmpty())
        @include('livewire.addons.index.catalog')
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {{-- Add-ons being added: they do not exist yet (patrones.md#operación-en-curso, point 10). --}}
            @foreach ($pending as $row)
                @include('livewire.addons.index.pending-card')
            @endforeach

            @foreach ($cards as $card)
                @include('livewire.addons.index.card')
            @endforeach
        </div>
    @endif

    {{-- Log of an add-on that could not be added --}}
    @include('livewire.partials.operation-log', [
        'logTitle' => $this->pendingLogTitle(),
        'logDescription' => __('The output of adding the add-on.'),
    ])

    <livewire:addons.create />

    @if ($managed !== null)
        <livewire:addons.manage :addon="$managed" :key="'addon-manage-'.$managed" />
    @endif

    <livewire:addons.open-in-client />
</div>
