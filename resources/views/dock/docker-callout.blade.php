{{--
    Docker does not answer: at the top of the views that need it
    (docs/diseno/patrones.md#estados-vacio-cargando-y-error). With `machine`,
    Dockyard uses its own machine and the callout offers to start it, through
    `startMachine` of the Livewire component. `recovering`: Dockyard starts it
    on its own after a drop; `failure`: why that failed, with «Reintentar» and
    «Ver registro» (patrones.md#si-la-máquina-se-detiene).
--}}
@props([
    'machine' => false,
    'starting' => false,
    'recovering' => false,
    'failure' => null,
])

@if ($machine && $recovering)
    <dock:callout variant="warning" :heading="__('The Dockyard machine stopped')" {{ $attributes }}>
        {{ __('Dockyard is starting it again.') }}

        <x-slot:actions>
            <dock:button size="sm" variant="primary" icon="play" :loading="true" disabled>
                {{ __('Starting…') }}
            </dock:button>
        </x-slot:actions>
    </dock:callout>
@elseif ($machine && $failure !== null && ! $starting)
    <dock:callout
        variant="warning"
        :heading="__('The Dockyard machine is not responding')"
        live="polite"
        {{ $attributes }}
    >
        {{-- prettier-ignore --}}
        <span class="selectable">{{ $failure }}</span>

        <x-slot:actions>
            <dock:button size="sm" variant="primary" icon="arrow-path" wire:click="startMachine">
                {{ __('Retry') }}
            </dock:button>
            <dock:button size="sm" :href="route('settings')" wire:navigate>{{ __('View log') }}</dock:button>
        </x-slot:actions>
    </dock:callout>
@elseif ($machine)
    <dock:callout variant="warning" :heading="__('The Dockyard machine is not responding')" {{ $attributes }}>
        {{ __('Start it to use your projects and add-ons.') }}

        <x-slot:actions>
            <dock:button
                size="sm"
                variant="primary"
                icon="play"
                wire:click="startMachine"
                :loading="$starting ? true : 'auto'"
                :disabled="$starting"
            >
                {{ $starting ? __('Starting…') : __('Start') }}
            </dock:button>
        </x-slot:actions>
    </dock:callout>
@else
    <dock:callout variant="warning" :heading="__('Docker is not responding')" {{ $attributes }}>
        {{ __('Start Docker Desktop, OrbStack or Colima. Dockyard will try again automatically.') }}
    </dock:callout>
@endif
