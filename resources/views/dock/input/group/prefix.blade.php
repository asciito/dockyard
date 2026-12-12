{{-- Fixed text before the input of a group. It also describes the input (InputGroupContext). --}}
@aware(['dockInputGroup' => null])

@php
    $dockInputGroup?->addAffix(\App\View\Components\Dock\SlotText::of($slot));
@endphp

<span
    {{ $attributes->class('flex items-center rounded-s-[inherit] border-e border-strong bg-surface-sunken px-3 text-body whitespace-nowrap text-muted') }}
>
    {{ $slot }}
</span>
