{{-- What a list shows while it has nothing yet. The default slot holds the action (a primary button). --}}
@props([
    'icon' => null,
    'title' => null,
    'description' => null,
    'level' => 2,
])

<div {{ $attributes->class('flex flex-col items-center py-12 text-center') }}>
    @if ($icon !== null)
        <dock:icon :name="$icon" variant="outline" class="mb-3 text-muted" />
    @endif
    @if ($title !== null)
        <dock:heading :level="$level" size="title">{{ $title }}</dock:heading>
    @endif
    @if ($description !== null)
        <dock:text class="mt-1">{{ $description }}</dock:text>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-6 flex items-center gap-2">{{ $slot }}</div>
    @endif
</div>
