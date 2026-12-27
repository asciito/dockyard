{{--
    Start, or restart and stop, a project, one of its services or an add-on.
    They call `start`, `restart` and `stop` on the Livewire component, with
    `target` as their argument when there is one. Whether they are offered at
    all is up to the page: without Docker or during an operation it does not
    render them.
--}}
@props([
    'state' => null,
    'size' => 'md',
    'compact' => false,
    'name' => null,
    'target' => null,
])

@php
    $state = \App\View\Components\Dock\RequiredProp::of('A set of lifecycle buttons', 'state', $state);

    $stopped = \App\View\Components\Dock\State::fromName($state) === \App\View\Components\Dock\State::Stopped;

    if ($compact && ($name === null || $name === '')) {
        throw new InvalidArgumentException('Compact lifecycle buttons need [name]: an icon alone does not say what it starts.');
    }

    $call = fn (string $method): string => $target === null ? $method : $method.'('.\Illuminate\Support\Js::from($target).')';
@endphp

@if ($compact)
    <div {{ $attributes->class('flex items-center gap-1') }}>
        @if ($stopped)
            <dock:button
                size="sm"
                variant="ghost"
                square
                icon="play"
                :label="__('Start :name', ['name' => $name])"
                wire:click="{{ $call('start') }}"
            />
        @else
            <dock:button
                size="sm"
                variant="ghost"
                square
                icon="arrow-path"
                :label="__('Restart :name', ['name' => $name])"
                wire:click="{{ $call('restart') }}"
            />
            <dock:button
                size="sm"
                variant="ghost"
                square
                icon="stop"
                :label="__('Stop :name', ['name' => $name])"
                wire:click="{{ $call('stop') }}"
            />
        @endif
    </div>
@elseif ($stopped)
    <dock:button :size="$size" variant="primary" icon="play" wire:click="{{ $call('start') }}" {{ $attributes }}>
        {{ __('Start') }}
    </dock:button>
@else
    <dock:button.group :label="__('Lifecycle')" {{ $attributes }}>
        <dock:button :size="$size" icon="arrow-path" wire:click="{{ $call('restart') }}">
            {{ __('Restart') }}
        </dock:button>
        <dock:button :size="$size" icon="stop" wire:click="{{ $call('stop') }}"> {{ __('Stop') }} </dock:button>
    </dock:button.group>
@endif
