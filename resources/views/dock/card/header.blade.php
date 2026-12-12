{{-- Card header: the title names the card around it; `actions` sit on the right. --}}
@aware(['density' => 'normal', 'dockCard' => null])

@props([
    'title' => null,
    'description' => null,
    'level' => 2,
])

@php
    // Only a title can name the card: without one, the card stays unnamed.
    $titleId = $title === null ? null : $dockCard?->claimTitleId();
@endphp

<div
    {{ $attributes->class(['flex items-start justify-between gap-4', \App\View\Components\Dock\Card::padding($density, 'header')]) }}
>
    <div class="min-w-0 space-y-0.5">
        @if ($title !== null)
            <dock:heading :level="$level" size="title" :id="$titleId">{{ $title }}</dock:heading>
        @endif
        @if ($description !== null)
            <dock:text size="small">{{ $description }}</dock:text>
        @endif
        {{ $slot }}
    </div>
    @isset($actions)
        <div {{ $actions->attributes->class('flex shrink-0 items-center gap-2') }}>{{ $actions }}</div>
    @endisset
</div>
