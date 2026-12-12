{{--
    On or off with immediate effect: a setting saved as it changes. A native checkbox
    with role="switch", so screen readers say «on» or «off» and Space toggles it.
    The label comes from the field around it (layout="inline"). `class` and `style`
    go to the root; every other attribute to the checkbox.
--}}
@aware(['dockField' => null])

@php
    $native = $attributes->except(['class', 'style']);
    $connection = $dockField?->connect($native) ?? [];
@endphp

<span {{ $attributes->only(['class', 'style'])->class('relative inline-flex shrink-0') }}>
    <input
        type="checkbox"
        role="switch"
        {{
            $native->merge($connection)->class([
                'peer h-5 w-9 cursor-pointer appearance-none rounded-full border border-strong bg-surface-sunken',
                'transition-colors duration-(--duration-fast) motion-reduce:transition-none',
                'checked:border-accent checked:bg-accent aria-invalid:border-danger',
                'focus-visible:focus-ring',
                'disabled:cursor-default disabled:opacity-(--opacity-disabled)',
            ])
        }}
    />
    <span
        aria-hidden="true"
        class="pointer-events-none absolute start-0.5 top-0.5 size-4 rounded-full bg-surface-raised shadow-xs transition-transform duration-(--duration-fast) ease-(--ease-standard) peer-checked:translate-x-4 peer-checked:bg-on-accent peer-disabled:opacity-(--opacity-disabled) motion-reduce:transition-none"
    ></span>
</span>
