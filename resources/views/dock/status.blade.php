{{--
    The state of a project or add-on as a badge. An operation in progress wins
    over the state, and is cut short when it does not fit: it can name a service
    or a database. The word says the state; it is not a live region, so the
    changes that polling brings are not announced one by one.
--}}
@props([
    'state' => null,
    'operation' => null,
])

@php
    $state = \App\View\Components\Dock\RequiredProp::of('A status', 'state', $state);

    $state = \App\View\Components\Dock\State::fromName($state);
@endphp

@if ($operation !== null)
    <dock:badge tone="accent" icon="loading" :title="$operation" {{ $attributes->class('min-w-0') }}>
        <span class="truncate">{{ __(':operation…', ['operation' => $operation]) }}</span>
    </dock:badge>
@else
    <dock:badge :tone="$state->tone()" dot {{ $attributes }}>{{ $state->word() }}</dock:badge>
@endif
