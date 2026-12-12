{{--
    A notice inside the page. The icon and the heading say what kind of notice it is,
    not only the colour. One that appears in response to something sets `live`:
    `polite` (role="status") in general, `assertive` (role="alert") only when it
    blocks what the user was doing.
--}}
@props([
    'variant' => 'info',
    'heading' => null,
    'icon' => null,
    'live' => null,
])

@php
    $tone = match ($variant) {
        'info', 'success', 'warning', 'danger' => \App\View\Components\Dock\Tone::from($variant),
        default => throw new InvalidArgumentException("Unknown callout variant [{$variant}]. Use info, success, warning or danger."),
    };

    $role = match ($live) {
        null => null,
        'polite' => 'status',
        'assertive' => 'alert',
        default => throw new InvalidArgumentException("Unknown callout live value [{$live}]. Use polite or assertive."),
    };
@endphp

<div {{ $attributes->merge(['role' => $role])->class(['flex gap-3 rounded-lg p-4 text-body', $tone->softClasses()]) }}>
    <dock:icon :name="$icon ?? $tone->iconName()" variant="mini" :class="$tone->iconClass()" />
    <div class="min-w-0 flex-1 space-y-1">
        @if ($heading !== null)
            <p class="text-heading">{{ $heading }}</p>
        @endif
        @if ($slot->isNotEmpty())
            <div>{{ $slot }}</div>
        @endif
        @isset($actions)
            <div {{ $actions->attributes->class('flex flex-wrap items-center gap-2 pt-2') }}>{{ $actions }}</div>
        @endisset
    </div>
</div>
