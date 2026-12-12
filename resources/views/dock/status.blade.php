{{--
    The state of a project or add-on as a badge. An operation in progress wins
    over the state. The word says the state; it is not a live region, so the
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
    <dock:badge tone="accent" icon="loading" {{ $attributes }}>
        {{ __(':operation…', ['operation' => $operation]) }}
    </dock:badge>
@else
    <dock:badge :tone="$state->tone()" dot {{ $attributes }}>{{ $state->word() }}</dock:badge>
@endif
