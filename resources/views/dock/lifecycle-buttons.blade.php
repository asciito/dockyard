{{--
    Start, or restart and stop, a project, one of its services or an add-on.
    They call `start`, `restart` and `stop` on the Livewire component, with
    `target` as their argument when there is one. Whether they are offered at
    all is up to the page: without Docker it does not render them, nor during
    an operation, except in the rows of a table, where they stay `disabled`
    and `running` names the action whose button shows the spinner.
--}}
@props([
    'state' => null,
    'size' => 'md',
    'compact' => false,
    'name' => null,
    'target' => null,
    'disabled' => false,
    'running' => null,
])

@php
    $state = \App\View\Components\Dock\RequiredProp::of('A set of lifecycle buttons', 'state', $state);

    if (! in_array($running, [null, 'start', 'restart', 'stop'], true)) {
        throw new InvalidArgumentException("Unknown running action [{$running}]. Use start, restart or stop.");
    }

    // The button that was pressed stays until its action ends, whatever the container goes through.
    $stopped = $running === null
        ? \App\View\Components\Dock\State::fromName($state) === \App\View\Components\Dock\State::Stopped
        : $running === 'start';
    $loading = fn (string $method): bool|string => $running === $method ? true : 'auto';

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
                :loading="$loading('start')"
                :disabled="$disabled"
                wire:click="{{ $call('start') }}"
            />
        @else
            <dock:button
                size="sm"
                variant="ghost"
                square
                icon="arrow-path"
                :label="__('Restart :name', ['name' => $name])"
                :loading="$loading('restart')"
                :disabled="$disabled"
                wire:click="{{ $call('restart') }}"
            />
            <dock:button
                size="sm"
                variant="ghost"
                square
                icon="stop"
                :label="__('Stop :name', ['name' => $name])"
                :loading="$loading('stop')"
                :disabled="$disabled"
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
