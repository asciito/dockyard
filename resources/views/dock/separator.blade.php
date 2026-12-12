{{--
    1 px line. Horizontal, it is an <hr> that separates sections; vertical, it is
    decoration between the items of a row and is hidden from assistive technology.
--}}
@props([
    'orientation' => 'horizontal',
    'label' => null,
])

@if ($orientation === 'vertical')
    <div aria-hidden="true" {{ $attributes->class('w-px self-stretch bg-subtle') }}></div>
@elseif ($orientation !== 'horizontal')
    @php
        throw new InvalidArgumentException("Unknown separator orientation [{$orientation}]. Use horizontal or vertical.");
    @endphp
@elseif ($label !== null)
    <div {{ $attributes->class('flex items-center gap-3') }}>
        <span aria-hidden="true" class="h-px flex-1 bg-subtle"></span>
        <span class="text-caption text-muted">{{ $label }}</span>
        <span aria-hidden="true" class="h-px flex-1 bg-subtle"></span>
    </div>
@else
    <hr {{ $attributes->class('border-subtle') }} />
@endif
