{{--
    One pair of a detail-list. The key sits on the left with a fixed width, or above
    the value when the list is narrower than 640 px or has two columns. `copy` adds a
    button that copies that text and says «Copiado» for 1.5 s in a polite live region.
--}}
@aware(['columns' => 1])

@props([
    'label' => null,
    'mono' => false,
    'copy' => null,
])

@php
    $beside = (int) $columns === 1;
@endphp

<div
    {{
        $attributes->class([
            'flex min-w-0 flex-col gap-1 py-3',
            '@min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:gap-4' => $beside,
        ])
    }}
>
    <dt @class(['shrink-0 text-small text-muted', '@min-[640px]:w-40' => $beside])>{{ $label }}</dt>
    <dd @class(['flex min-w-0 flex-1 items-center gap-2', 'text-body text-ink' => ! $mono])>
        <span @class(['min-w-0 break-all', 'font-mono text-code-inline text-ink' => $mono])>{{ $slot }}</span>
        @if ($copy !== null)
            <span class="ms-auto flex shrink-0 items-center gap-1" x-data="dockCopy">
                <span
                    aria-live="polite"
                    class="text-caption text-success-ink"
                    x-text="copied ? {{ \Illuminate\Support\Js::from(__('Copied')) }} : ''"
                ></span>
                <dock:button
                    size="xs"
                    variant="ghost"
                    square
                    icon="clipboard-document"
                    :label="__('Copy :label', ['label' => $label])"
                    x-on:click="copy({{ \Illuminate\Support\Js::from($copy) }})"
                />
            </span>
        @endif
    </dd>
</div>
