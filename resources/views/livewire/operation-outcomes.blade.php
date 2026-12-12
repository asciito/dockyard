<div hidden>
    @if ($poll !== null)
        {{-- wire:poll keeps the interval it started with: the key creates the element again when the pace changes. --}}
        <div role="none" wire:key="operation-outcomes-poll-{{ $poll }}" wire:poll.{{ $poll }}="refreshState"></div>
    @endif
</div>
