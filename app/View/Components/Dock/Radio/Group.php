<?php

namespace App\View\Components\Dock\Radio;

use App\View\Components\Dock\ControlSize;
use App\View\Components\Dock\RadioGroupContext;
use App\View\Components\Dock\RequiredProp;
use Closure;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;

/**
 * One choice among several: a <fieldset> whose <legend> is `label`, with
 * native radios that share a name, so the arrow keys move the choice and
 * Tab enters and leaves the group.
 *
 * `default` is a vertical list; `segmented` is joined buttons like macOS's
 * segmented control, and its legend is for screen readers only, because it
 * sits in bars and headers whose context is already visible; `cards` is a
 * grid of cards. The group's `wire:model` (or `x-model`) and `name` go to
 * every radio; other attributes stay on the fieldset.
 */
class Group extends Component
{
    private const OPTIONS = [
        'default' => 'flex flex-col gap-3',
        'segmented' => 'inline-flex gap-0.5 rounded-lg bg-surface-sunken p-0.5',
        'cards' => 'grid gap-2 sm:grid-cols-2',
    ];

    /**
     * The sizes of a segmented group (ControlSize).
     */
    private const SIZES = ['sm', 'md'];

    public RadioGroupContext $dockRadioGroup;

    public string $label;

    public function __construct(
        ?string $label = null,
        public string $variant = 'default',
        public string $size = 'md',
    ) {
        $this->label = RequiredProp::of('A radio group', 'label', $label);

        if (! array_key_exists($variant, self::OPTIONS)) {
            throw new InvalidArgumentException("Unknown radio group variant [{$variant}]. Use default, segmented or cards.");
        }

        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException("Unknown radio group size [{$size}]. Use sm or md.");
        }

        $this->dockRadioGroup = new RadioGroupContext(
            $variant,
            $size,
            fn (): ComponentAttributeBag => $this->attributes ?? new ComponentAttributeBag,
        );
    }

    public function rootAttributes(): ComponentAttributeBag
    {
        return $this->attributes
            ->whereDoesntStartWith(['wire:model', 'x-model'])
            ->except('name')
            ->class('min-w-0');
    }

    public function legendClasses(): string
    {
        return $this->variant === 'segmented' ? 'sr-only' : 'mb-3 text-heading text-ink';
    }

    public function optionsClasses(): string
    {
        $classes = self::OPTIONS[$this->variant];

        if ($this->variant === 'segmented') {
            $classes .= ' '.ControlSize::from($this->size)->heightClass();
        }

        return $classes;
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <fieldset {{ $rootAttributes() }}>
                <legend class="{{ $legendClasses() }}">{{ $label }}</legend>
                <div class="{{ $optionsClasses() }}">{{ $slot }}</div>
            </fieldset>
            BLADE;
    }
}
