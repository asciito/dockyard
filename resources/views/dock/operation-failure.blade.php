{{--
    Why the last operation failed, or the warning it ended with
    (docs/diseno/patrones.md#operacion-en-curso). A callout with the whole
    message, or with `compact` one line with its start and the rest in a
    tooltip. The home folder shows as `~` in both.
--}}
@props([
    'message' => null,
    'variant' => 'danger',
    'compact' => false,
    'live' => null,
])

@php
    $message = \App\View\PathMask::mask(\App\View\Components\Dock\RequiredProp::of('An operation failure', 'message', $message));
    $start = \Illuminate\Support\Str::limit($message, 60);

    [$heading, $summary] = match ($variant) {
        'danger' => [__('The last operation failed'), __('Failed: :message', ['message' => $start])],
        'warning' => [__('The last operation ended with a warning'), __('Warning: :message', ['message' => $start])],
        default => throw new InvalidArgumentException("Unknown operation failure variant [{$variant}]. Use danger or warning."),
    };
@endphp

@if ($compact)
    <dock:tooltip :content="$message">
        <dock:text size="small" :tone="$variant" {{ $attributes->class('truncate') }}> {{ $summary }} </dock:text>
    </dock:tooltip>
@else
    <dock:callout :variant="$variant" :heading="$heading" :live="$live" {{ $attributes }}>
        {{-- prettier-ignore --}}
        <div class="selectable break-words whitespace-pre-line">{{ $message }}</div>
        @isset($actions)
            <x-slot:actions>
                {{ $actions }}
            </x-slot:actions>
        @endisset
    </dock:callout>
@endif
