{{--
    A window over the view: a native <dialog> opened with showModal(), so focus stays inside,
    Escape closes it and the rest of the page is inert. `wire:model` (or `x-model`) opens and
    closes it; anything inside closes it with `close()`. `size` widens a dialog (sm or md). The `header` slot sits under the title,
    fixed at the top of a flyout (tabs); the `footer` slot holds the actions. `cover` fills the
    whole window on the canvas, centred, for the launch layer (patrones.md#arranque): the window
    can be dragged by it, and it is never dismissible.

    Livewire must not touch the dialog's own attributes: showModal() sets `open`, which a
    re-render would remove. The title ids come from the `id`, or else from `wire:model` (or
    `x-model`), so they stay the same.
--}}
@props([
    'variant' => 'dialog',
    'size' => 'sm',
    'title' => null,
    'description' => null,
])

@php
    $cover = $variant === 'cover';
    $dismissible = ! $cover;

    $dialogWidth = match ($size) {
        'sm' => 'w-panel-sm',
        'md' => 'w-panel-md',
        default => throw new InvalidArgumentException("Unknown modal size [{$size}]. Use sm or md."),
    };

    $variantClasses = match ($variant) {
        'dialog' => 'm-auto rounded-xl bg-surface-raised shadow-lg '.$dialogWidth,
        'flyout' => 'inset-y-2 end-2 start-auto m-0 h-auto max-h-none w-panel-md rounded-xl bg-surface-raised shadow-lg',
        'cover' => 'inset-0 m-0 size-full max-h-none max-w-none bg-canvas app-drag',
        default => throw new InvalidArgumentException("Unknown modal variant [{$variant}]. Use dialog, flyout or cover."),
    };

    $id = \App\View\Components\Dock\ControlId::of($attributes, kind: 'modal');
    $titleId = $title === null ? null : $id.'-title';
    $descriptionId = $description === null ? null : $id.'-description';
@endphp

<dialog
    {{
        $attributes
            ->merge([
                'aria-labelledby' => $titleId,
                'aria-describedby' => $descriptionId,
            ])
            ->class([
                'border-0 p-0 text-body text-ink',
                $variantClasses,
            ])
    }}
    x-data="dockModal({ dismissible: @js($dismissible) })"
    x-modelable="isOpen"
    wire:ignore.self
    data-dock-modal
    data-variant="{{ $variant }}"
>
    <div
        @class([
            'relative flex flex-col pt-6',
            'h-full' => $variant === 'flyout',
            'pb-6' => ! isset($footer),
            'h-full items-center justify-center text-center' => $cover,
        ])
    >
        @if ($title !== null || $description !== null || isset($header))
            <div @class(['shrink-0 space-y-1 px-6 pb-4', 'pe-14' => $dismissible, 'w-panel-sm app-no-drag' => $cover])>
                @if ($title !== null)
                    <dock:heading
                        :level="2"
                        size="title"
                        :id="$titleId"
                        tabindex="-1"
                        data-dock-modal-title
                        class="outline-none"
                    >
                        {{ $title }}
                    </dock:heading>
                @endif
                @if ($description !== null)
                    <dock:text :id="$descriptionId">{{ $description }}</dock:text>
                @endif
                @isset($header)
                    <div {{ $header->attributes->class('pt-3') }}>{{ $header }}</div>
                @endisset
            </div>
        @endif

        <div
            @class(['px-6', 'min-h-0 flex-1 overflow-y-auto' => $variant === 'flyout', 'w-panel-sm app-no-drag' => $cover])
            data-dock-modal-body
        >
            {{ $slot }}
        </div>

        @isset($footer)
            <div
                {{ $footer->attributes->class(['flex shrink-0 items-center gap-2 p-6', $cover ? 'justify-center app-no-drag' : 'justify-end']) }}
            >
                {{ $footer }}
            </div>
        @endisset

        @if ($dismissible)
            <dock:button
                variant="ghost"
                size="sm"
                square
                icon="x-mark"
                :label="__('Close')"
                class="absolute end-4 top-4"
                data-dock-modal-close
                x-on:click="close()"
            />
        @endif
    </div>
</dialog>
