<?php

namespace App\View;

use Illuminate\View\ComponentAttributeBag;

/**
 * A button a component decides to offer, for the view to render as a
 * `<dock:button>` without choosing anything: what it says, what it does (a
 * Livewire action in $click, or a link in $href) and how it looks.
 */
final readonly class ActionButton
{
    public function __construct(
        public string $label,
        public ?string $click = null,
        public ?string $href = null,
        public bool $navigate = false,
        public string $variant = 'secondary',
        public ?string $icon = null,
        public bool $disabled = false,
    ) {}

    /**
     * Its `wire:click` and `wire:navigate`, as attributes for the button. A
     * bag passes the action as it is written: bound, Blade would escape its
     * quotes in the HTML.
     */
    public function attributes(): ComponentAttributeBag
    {
        return new ComponentAttributeBag(array_filter([
            'wire:click' => $this->click,
            'wire:navigate' => $this->navigate,
        ]));
    }
}
