{{-- Card content. `flush` drops the side padding, for a table or a list with dividers. --}}
@aware(['density' => 'normal'])

@props([
    'flush' => false,
])

<div {{ $attributes->class(\App\View\Components\Dock\Card::padding($density, $flush ? 'flush' : 'body')) }}>
    {{ $slot }}
</div>
