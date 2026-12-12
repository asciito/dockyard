{{--
    One option of a radio.group, which gives it its name, its binding and its look.
    The whole option is a <label>, so clicking anywhere chooses it. The text names the
    radio and the description describes it; `lang` marks a label written in another
    language. The chosen option never relies on colour alone: it gets a dot, a raised
    surface or a thicker border.
--}}
@aware(['dockRadioGroup' => null])

@props([
    'value' => null,
    'label' => null,
    'description' => null,
    'icon' => null,
    'lang' => null,
])

@php
    $value = \App\View\Components\Dock\RequiredProp::of('A radio', 'value', $value);
    $label = \App\View\Components\Dock\RequiredProp::of('A radio', 'label', $label);

    if ($dockRadioGroup === null) {
        throw new InvalidArgumentException('A radio goes inside a radio.group: it gives the radio its name and binding.');
    }

    $value = (string) $value;
    $id = $attributes->get('id') ?: $dockRadioGroup->radioId($value);
    $variant = $dockRadioGroup->variant;

    $native = $attributes
        ->except(['class', 'style'])
        ->merge($dockRadioGroup->bindings())
        ->merge([
            'id' => $id,
            'name' => $dockRadioGroup->name(),
            'value' => $value,
            'aria-labelledby' => $id.'-label',
            'aria-describedby' => $description !== null ? $id.'-description' : null,
        ]);

    // The text that names the radio; null attributes are left out.
    $labelAttributes = new Illuminate\View\ComponentAttributeBag(['id' => $id.'-label', 'lang' => $lang]);
@endphp

@if ($variant === 'segmented')
    <label {{ $attributes->only(['class', 'style'])->class('relative flex') }}>
        <input type="radio" {{ $native->class('peer sr-only') }} />
        <span
            @class([
                'flex cursor-pointer items-center gap-1.5 rounded-md px-3 font-medium whitespace-nowrap text-muted',
                'transition-colors duration-(--duration-fast) motion-reduce:transition-none',
                'peer-checked:bg-surface peer-checked:text-ink peer-checked:shadow-xs peer-not-checked:hover:bg-hover',
                'peer-focus-visible:focus-ring',
                'peer-disabled:cursor-default peer-disabled:opacity-(--opacity-disabled)',
                $dockRadioGroup->size === 'sm' ? 'text-small' : 'text-body',
            ])
        >
            @if ($icon !== null)
                <dock:icon :name="$icon" />
            @endif
            <span {{ $labelAttributes }}>{{ $label }}</span>
        </span>
    </label>
@elseif ($variant === 'cards')
    <label
        {{
            $attributes->only(['class', 'style'])->class([
                'flex cursor-pointer items-start gap-3 rounded-lg border border-subtle bg-surface p-3',
                'transition-colors duration-(--duration-fast) motion-reduce:transition-none',
                'not-has-checked:hover:bg-hover has-checked:border-accent has-checked:bg-accent-soft has-checked:ring-1 has-checked:ring-accent',
                'has-focus-visible:focus-ring',
                'has-disabled:cursor-default has-disabled:opacity-(--opacity-disabled)',
            ])
        }}
    >
        <input type="radio" {{ $native->class('peer sr-only') }} />
        @if ($icon !== null)
            <dock:icon :name="$icon" variant="mini" class="text-muted peer-checked:text-accent" />
        @endif
        <span class="flex min-w-0 flex-col gap-0.5">
            <span {{ $labelAttributes->class('text-heading text-ink') }}>{{ $label }}</span>
            @if ($description !== null)
                <span id="{{ $id }}-description" class="text-small text-muted">{{ $description }}</span>
            @endif
        </span>
    </label>
@else
    <label {{ $attributes->only(['class', 'style'])->class('flex cursor-pointer items-start gap-2') }}>
        <span class="relative flex h-5 shrink-0 items-center">
            <input
                type="radio"
                {{
                    $native->class([
                        'peer size-4 cursor-pointer appearance-none rounded-full border border-strong bg-surface checked:border-accent',
                        'focus-visible:focus-ring',
                        'disabled:cursor-default disabled:opacity-(--opacity-disabled)',
                    ])
                }}
            />
            <span
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 m-auto hidden size-2 rounded-full bg-accent peer-checked:block"
            ></span>
        </span>
        <span class="flex min-w-0 flex-col gap-0.5">
            <span {{ $labelAttributes->class('text-body text-ink') }}>{{ $label }}</span>
            @if ($description !== null)
                <span id="{{ $id }}-description" class="text-small text-muted">{{ $description }}</span>
            @endif
        </span>
    </label>
@endif
