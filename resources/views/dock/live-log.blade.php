{{--
    The output of an operation while it runs, or a log that never ends, such as the container
    logs (status `live`) (docs/diseno/componentes.md#live-log). The view passes the end of the
    log, as Operations::log() reads it, and the status; the Livewire component around it polls.
    It follows the end as text arrives unless the user paused it or scrolled up, and announces
    the end once. The browser side is resources/js/dock/live-log.js.
--}}
@props([
    'log' => null,
    'status' => 'running',
    'label' => null,
    'maxHeight' => 'md',
])

@php
    $log = \App\View\Components\Dock\RequiredProp::of('A live log', 'log', $log);

    [$tone, $icon, $word, $announcement] = match ($status) {
        'running' => ['accent', 'loading', __('In progress'), ''],
        'live' => ['accent', 'signal', __('Live'), ''],
        'succeeded' => ['success', null, __('Finished'), __('The operation finished.')],
        'failed' => ['danger', null, __('Failed'), __('The operation failed.')],
        'cancelled' => ['neutral', null, __('Cancelled'), __('The operation was cancelled.')],
        default => throw new InvalidArgumentException("Unknown live log status [{$status}]. Use running, live, succeeded, failed or cancelled."),
    };

    $running = in_array($status, ['running', 'live'], true);
    $label ??= __('Log');
@endphp

<div {{ $attributes->class('space-y-2') }} x-data="dockLiveLog" data-dock-live-log>
    @if ($log === '')
        <div
            class="flex items-center justify-between gap-3 rounded-lg border border-subtle bg-surface-sunken py-2 ps-4 pe-2"
        >
            <dock:text
                size="small"
                >{{ $status === 'live' ? __('No logs yet.') : __('Waiting for the output…') }}</dock:text
            >
            <dock:badge :tone="$tone" :icon="$icon">{{ $word }}</dock:badge>
        </div>
    @else
        <dock:code :code="$log" language="log" :label="$label" :max-height="$maxHeight" scroll-to-end>
            <x-slot:tools>
                @if ($status === 'live')
                    {{-- Paused, a live log stops changing: the badge says so. --}}
                    <dock:badge :tone="$tone" :icon="$icon" x-show="following">{{ $word }}</dock:badge>
                    <dock:badge tone="neutral" x-show="!following" x-cloak>{{ __('Paused') }}</dock:badge>
                @else
                    <dock:badge :tone="$tone" :icon="$icon">{{ $word }}</dock:badge>
                @endif
                @if ($running)
                    <dock:button size="xs" variant="ghost" x-on:click="toggle()">
                        <span x-text="following ? @js(__('Pause')) : @js(__('Follow'))">{{ __('Pause') }}</span>
                    </dock:button>
                @endif
            </x-slot:tools>
        </dock:code>
    @endif

    {{-- Empty while it runs: the end is announced once, when the status changes. --}}
    <div role="status" aria-live="polite" class="sr-only">{{ $announcement }}</div>
</div>
