@if ($logs === null)
    {{-- The logs could not be read: no poll until «Retry» reads them again. --}}
    <div>
        <dock:callout variant="danger" :heading="__('The logs could not be read')" live="polite">
            {{ __('Try again. If it keeps happening, the details are in Dockyard\'s log, in Settings › Maintenance.') }}
            <x-slot:actions>
                <dock:button size="sm" wire:click="follow">{{ __('Retry') }}</dock:button>
            </x-slot:actions>
        </dock:callout>
    </div>
@else
    {{-- Polls only while visible; «Pausar» or scrolling up sets `paused` and the polls read nothing. --}}
    <div wire:poll.2s.visible="follow" x-on:dock-live-log-follow="$wire.$set('paused', !$event.detail.following)">
        <dock:live-log :log="$logs" status="live" :label="$label" :max-height="$maxHeight" />
    </div>
@endif
