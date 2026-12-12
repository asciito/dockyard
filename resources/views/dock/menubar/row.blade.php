{{--
    One row of the menu bar panel: a menu item, highlighted in the accent on hover or focus.
    `state` puts a state dot before the text and says the state to assistive technology;
    `meta` adds muted text, after «·» when there is a state and at the right when there is not.
    The `actions` slot holds `menu` buttons, hidden until the row is highlighted but always
    reachable with → from the row.

    `class`, `style` and `wire:key` go to the row, the rest (wire:click) to its button.
--}}
@props([
    'state' => null,
    'meta' => null,
    'disabled' => false,
])

@php
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $state = $state === null ? null : \App\View\Components\Dock\State::fromName($state);
    $highlight = 'group-hover/menu-row:text-on-accent group-focus-within/menu-row:text-on-accent';
    // The state is joined to the name without a space, so it reads «shop, En ejecución».
    $name = new \Illuminate\Support\HtmlString(
        trim($slot->toHtml()).($state === null ? '' : '<span class="sr-only">, '.e($state->word()).'</span>'),
    );
    $dotClasses = \Illuminate\Support\Arr::toCssClasses([
        'rounded-full',
        'group-hover/menu-row:ring-1 group-hover/menu-row:ring-on-accent group-focus-within/menu-row:ring-1 group-focus-within/menu-row:ring-on-accent' => ! $disabled,
    ]);
@endphp

<div
    role="none"
    {{
        $attributes->only(['class', 'style', 'wire:key'])->class([
            'group/menu-row flex h-menu-row shrink-0 items-center rounded-menu',
            'hover:bg-accent focus-within:bg-accent' => ! $disabled,
        ])
    }}
    data-dock-menu-row
>
    <button
        type="button"
        role="menuitem"
        tabindex="-1"
        x-bind:tabindex="isActiveMenuItem($el) ? 0 : -1"
        {{
            $attributes->except(['class', 'style', 'wire:key'])->class([
                'flex h-full min-w-0 flex-1 cursor-default items-center gap-1.5 rounded-menu px-2.5 text-start outline-none',
                $highlight => ! $disabled,
                'opacity-(--opacity-disabled)' => $disabled,
            ])
        }}
        @disabled($disabled)
        data-dock-menu-item
    >
        @if ($state !== null)
            {{-- On the accent, a ring keeps the dot visible (a busy dot is the accent itself). --}}
            <dock:state-dot :state="$state->value" :class="$dotClasses" />
        @endif

        <span class="min-w-0 truncate">
            {{ $name }}
            @if ($meta !== null && $state !== null)
                <span @class(['text-muted', $highlight => ! $disabled])>· {{ $meta }}</span>
            @endif
        </span>

        @if ($meta !== null && $state === null)
            <span @class(['ms-auto shrink-0 ps-3 text-muted', $highlight => ! $disabled])>{{ $meta }}</span>
        @endif
    </button>

    @isset($actions)
        <div
            role="none"
            class="flex shrink-0 items-center gap-0.5 pe-1 opacity-0 group-focus-within/menu-row:opacity-100 group-hover/menu-row:opacity-100"
            data-dock-menu-actions
        >
            {{ $actions }}
        </div>
    @endisset
</div>
