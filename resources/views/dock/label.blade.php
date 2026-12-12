{{-- The label of a control. Inside a field it is already connected; on its own it takes `for`. --}}
@props([
    'badge' => null,
])

<label {{ $attributes->class('inline-flex items-center gap-2 text-heading text-ink') }}>
    {{ $slot }}
    @if ($badge !== null)
        <dock:badge>{{ $badge }}</dock:badge>
    @endif
</label>
