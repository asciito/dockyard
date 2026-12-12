{{--
    A native 16 px checkbox. `indeterminate` shows the mixed state: browsers only set it
    from JavaScript, so resources/js/dock/checkbox.js mirrors data-dock-indeterminate
    into the property. `class` and `style` go to the root; every other attribute to the
    checkbox.
--}}
@aware(['dockField' => null])

@props([
    'indeterminate' => false,
])

@php
    $native = $attributes->except(['class', 'style']);
    $value = $native->get('value');

    // Checkboxes of a list share their binding: the value tells their ids apart.
    $connection = $dockField?->connect(
        $native->merge(['id' => \App\View\Components\Dock\ControlId::of($native, value: is_scalar($value) ? (string) $value : null)]),
    ) ?? [];
    $connection['data-dock-indeterminate'] = $indeterminate ? 'true' : 'false';
@endphp

<span {{ $attributes->only(['class', 'style'])->class('relative inline-flex size-4 shrink-0') }}>
    <input
        type="checkbox"
        {{
            $native->merge($connection)->class([
                'peer size-4 cursor-pointer appearance-none rounded-sm border border-strong bg-surface',
                'checked:border-accent checked:bg-accent indeterminate:border-accent indeterminate:bg-accent aria-invalid:border-danger',
                'focus-visible:focus-ring',
                'disabled:cursor-default disabled:opacity-(--opacity-disabled)',
            ])
        }}
    />
    <dock:icon
        name="check"
        class="pointer-events-none absolute inset-0 hidden text-on-accent peer-checked:block peer-indeterminate:hidden"
    />
    <dock:icon
        name="minus"
        class="pointer-events-none absolute inset-0 hidden text-on-accent peer-indeterminate:block"
    />
</span>
