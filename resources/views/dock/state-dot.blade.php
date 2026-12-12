{{--
    The state dot alone, for dense rows. It goes next to a text that says the
    state; where there is none, `label` names it («Router: en ejecución»).
    `busy` beats while the operation lasts; `ping` sends three waves when the
    dot turns to running (the router only). Both stand still with reduced motion.
--}}
@props([
    'state' => null,
    'size' => 'md',
    'ping' => false,
    'label' => null,
])

@php
    $state = \App\View\Components\Dock\RequiredProp::of('A state dot', 'state', $state);

    $state = \App\View\Components\Dock\State::fromName($state);

    $sizeClass = match ($size) {
        'sm' => 'size-dot-sm',
        'md' => 'size-dot-md',
        'lg' => 'size-dot-lg',
        default => throw new InvalidArgumentException("Unknown state dot size [{$size}]. Use sm, md or lg."),
    };

    $naming = $label === null ? ['aria-hidden' => 'true'] : ['role' => 'img', 'aria-label' => $label];
@endphp

<span
    {{ $attributes->merge($naming)->class(['relative inline-flex shrink-0', $sizeClass]) }}
    data-state="{{ $state->value }}"
>
    @if ($ping && $state === \App\View\Components\Dock\State::Running)
        <span class="{{ $state->mark() }} absolute inset-0 animate-state-ping rounded-full motion-reduce:hidden"></span>
    @endif
    <span
        @class([
            'relative size-full rounded-full',
            $state->mark(),
            'animate-state-beat motion-reduce:animate-none' => $state === \App\View\Components\Dock\State::Busy,
        ])
    ></span>
</span>
