<?php

namespace App\View\Components\Dock\Input;

use App\View\Components\Dock\InputGroupContext;
use Closure;
use Illuminate\View\Component;

/**
 * An input joined to fixed text (`https://`, `.localhost`) or to a button.
 *
 * The group draws the border, the focus ring and the error border; the input
 * inside drops its own. It is as tall as its input's size. The affixes
 * describe the input through a hidden summary (see InputGroupContext).
 */
class Group extends Component
{
    public InputGroupContext $dockInputGroup;

    public function __construct()
    {
        $this->dockInputGroup = new InputGroupContext;
    }

    /*
     * A button inside the group keeps only the border that separates it from
     * the input; the group's corners round the last one.
     */
    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <div {{ $attributes->class([
                'flex w-full items-stretch rounded-lg border border-strong bg-surface',
                'has-[input:focus-visible,select:focus-visible]:focus-ring',
                'has-aria-invalid:border-danger',
                '[&>button]:h-auto [&>button]:rounded-none [&>button]:border-y-0 [&>button]:border-e-0 [&>button]:border-s [&>button]:border-strong [&>button]:shadow-none [&>button:last-of-type]:rounded-e-[inherit]',
                $dockInputGroup->heightClass(),
            ]) }}>
                {{ $slot }}
                @if ($dockInputGroup->hasInput())
                    <span id="{{ $dockInputGroup->summaryId() }}" hidden>{{ $dockInputGroup->summary() }}</span>
                @endif
            </div>
            BLADE;
    }
}
