{{--
    One check of the system (Docker, router, CA, DNS, the dockyard command).
    The icon names the result, because the title only says what is checked.
    The actions in the slot go below the text when the row is narrower than 640 px.
--}}
@props([
    'state' => null,
    'title' => null,
    'description' => null,
])

@php
    $state = \App\View\Components\Dock\RequiredProp::of('A check row', 'state', $state);
    $title = \App\View\Components\Dock\RequiredProp::of('A check row', 'title', $title);

    [$icon, $colour, $word] = match ($state) {
        'ok' => [\App\View\Components\Dock\Tone::Success->iconName(), \App\View\Components\Dock\Tone::Success->iconClass(), __('Passed')],
        'warning' => [\App\View\Components\Dock\Tone::Warning->iconName(), \App\View\Components\Dock\Tone::Warning->iconClass(), __('Warning')],
        'error' => [\App\View\Components\Dock\Tone::Danger->iconName(), \App\View\Components\Dock\Tone::Danger->iconClass(), __('Error')],
        'missing' => ['x-circle', \App\View\Components\Dock\Tone::Neutral->iconClass(), __('Missing')],
        'checking' => ['loading', 'text-busy', __('Checking')],
        default => throw new InvalidArgumentException("Unknown check state [{$state}]. Use ok, warning, error, missing or checking."),
    };
@endphp

<div {{ $attributes->class('@container border-t border-subtle py-3 first:border-t-0') }}>
    <div class="flex flex-col gap-3 @min-[640px]:flex-row @min-[640px]:items-center">
        <div class="flex min-w-0 flex-1 items-start gap-3">
            <dock:icon :name="$icon" variant="mini" :label="$word" :class="$colour" />
            <div class="min-w-0">
                <p class="text-heading text-ink">{{ $title }}</p>
                @if ($description !== null)
                    <p class="mt-0.5 text-small break-words text-muted">{{ $description }}</p>
                @endif
            </div>
        </div>
        @if ($slot->isNotEmpty())
            <div class="flex shrink-0 flex-wrap items-center gap-2 ps-8 @min-[640px]:ps-0">{{ $slot }}</div>
        @endif
    </div>
</div>
