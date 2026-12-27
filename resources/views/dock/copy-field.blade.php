{{--
    A long value to take elsewhere (a public address, a token): one line that does not
    wrap, in a read-only field with its copy button inside. Focusing it selects all of it.
    The slot is an action on the value, at the end of the label's line.
--}}
@props([
    'label' => null,
    'value' => '',
])

@php
    $label = \App\View\Components\Dock\RequiredProp::of('A copy field', 'label', $label);
    $id = \App\View\Components\Dock\ControlId::derive('copy', value: $label);
@endphp

<div {{ $attributes->class('flex min-w-0 flex-col gap-1.5') }}>
    <div class="flex items-center justify-between gap-3 text-small">
        <label for="{{ $id }}" class="min-w-0 truncate text-muted">{{ $label }}</label>
        {{ $slot }}
    </div>
    <div
        class="flex h-control-sm items-center gap-1 rounded-lg border border-subtle bg-surface-sunken ps-3 pe-1 has-[input:focus-visible]:focus-ring"
        x-data="dockCopy"
    >
        <input
            id="{{ $id }}"
            type="text"
            value="{{ $value }}"
            readonly
            class="min-w-0 flex-1 truncate bg-transparent font-mono text-code-inline text-ink focus-visible:outline-none"
            x-on:focus="$el.select()"
        />
        <dock:button
            size="xs"
            variant="ghost"
            square
            :label="__('Copy :label', ['label' => $label])"
            x-on:click="copy({{ \Illuminate\Support\Js::from($value) }})"
        >
            <dock:icon name="clipboard-document" class="text-muted" x-show="!copied" />
            <dock:icon name="check" class="text-success-ink" x-show="copied" x-cloak />
        </dock:button>
        <span
            class="sr-only"
            aria-live="polite"
            x-text="copied ? {{ \Illuminate\Support\Js::from(__('Copied')) }} : ''"
        ></span>
    </div>
</div>
