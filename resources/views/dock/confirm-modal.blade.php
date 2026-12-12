{{--
    A dialog that confirms one action (docs/diseno/patrones.md#confirmacion-de-acciones-destructivas).
    Focus starts on «Cancelar», never on the action. Confirming calls `action` on the Livewire
    component and the button shows it is loading. The modal follows its wire:model: the action
    closes it by setting that property to false, so a failure it reports leaves it open.
--}}
@props([
    'title' => null,
    'description' => null,
    'confirm' => null,
    'cancel' => null,
    'variant' => 'danger',
    'action' => null,
])

@php
    // An empty title, button text or action is as missing as an absent one.
    $title = \App\View\Components\Dock\RequiredProp::of('A confirm modal', 'title', $title === '' ? null : $title);
    $confirm = \App\View\Components\Dock\RequiredProp::of('A confirm modal', 'confirm', $confirm === '' ? null : $confirm);
    $action = \App\View\Components\Dock\RequiredProp::of('A confirm modal', 'action', $action === '' ? null : $action);

    $confirmVariant = match ($variant) {
        'danger' => 'danger',
        'default' => 'primary',
        default => throw new InvalidArgumentException("Unknown confirm modal variant [{$variant}]. Use danger or default."),
    };
@endphp

<dock:modal :title="$title" :description="$description" role="alertdialog" {{ $attributes }}>
    <x-slot:footer>
        <dock:button variant="ghost" autofocus x-on:click="close()">{{ $cancel ?? __('Cancel') }}</dock:button>
        <dock:button :variant="$confirmVariant" wire:click="{{ $action }}">{{ $confirm }}</dock:button>
    </x-slot:footer>
</dock:modal>
