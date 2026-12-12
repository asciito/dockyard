{{--
    Refreshes the component's state at its pace: $poll, named $pollKey.
    wire:poll keeps the interval it started with: the key creates the element again when the pace changes.
--}}
<div role="none" hidden wire:key="{{ $pollKey }}-poll-{{ $poll }}" wire:poll.{{ $poll }}="refreshState"></div>
