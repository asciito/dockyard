{{-- Card footer: a sunken strip with the card's actions on the right. --}}
@aware(['density' => 'normal'])

<div
    {{ $attributes->class(['flex items-center justify-end gap-2 rounded-b-xl border-t border-subtle bg-surface-sunken', \App\View\Components\Dock\Card::padding($density, 'footer')]) }}
>
    {{ $slot }}
</div>
