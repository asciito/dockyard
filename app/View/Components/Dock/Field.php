<?php

namespace App\View\Components\Dock;

use Closure;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * The unit of a form: label, control, description and error, connected.
 *
 * The control inside connects itself through `dockField` (see FieldContext):
 * `<label for>`, `aria-describedby` and `aria-invalid` need no wiring in the
 * view. `stacked` puts the label above the control; `inline` puts the control
 * on the left, for checkboxes and switches.
 */
class Field extends Component
{
    public FieldContext $dockField;

    public string $label;

    public function __construct(
        ?string $label = null,
        public ?string $description = null,
        public ?string $badge = null,
        public ?string $name = null,
        public string $layout = 'stacked',
    ) {
        $this->label = RequiredProp::of('A field', 'label', $label);

        if (! in_array($layout, ['stacked', 'inline'], true)) {
            throw new InvalidArgumentException("Unknown field layout [{$layout}]. Use stacked or inline.");
        }

        $this->dockField = new FieldContext($name, $description !== null);
    }

    public function render(): Closure
    {
        return fn (): string => $this->layout === 'inline' ? self::INLINE : self::STACKED;
    }

    /*
     * Two rows, the label with its description and the control with its
     * error, on a subgrid: in a grid of fields, the controls of one row line
     * up even when one description takes more lines than another. Outside
     * a grid the subgrid has no effect and the rows simply stack.
     */
    private const STACKED = <<<'BLADE'
        <div {{ $attributes->class('row-span-2 grid grid-rows-subgrid content-start gap-1.5') }}>
            <div class="flex flex-col gap-0.5">
                <dock:label :for="$dockField->controlId()" :badge="$badge">{{ $label }}</dock:label>
                @if ($description !== null)
                    <dock:description :id="$dockField->descriptionId()">{{ $description }}</dock:description>
                @endif
            </div>
            <div class="flex flex-col gap-1.5">
                {{ $slot }}
                <dock:error :id="$dockField->errorId()" :message="$dockField->error()" />
            </div>
        </div>
        BLADE;

    /*
     * The control sits in a box as tall as the first line of the label, so a
     * 20 px switch or a 16 px checkbox lines up with it.
     */
    private const INLINE = <<<'BLADE'
        <div {{ $attributes->class('flex items-start gap-3') }}>
            <div class="flex h-5 shrink-0 items-center">{{ $slot }}</div>
            <div class="flex min-w-0 flex-col gap-0.5">
                <dock:label :for="$dockField->controlId()" :badge="$badge">{{ $label }}</dock:label>
                @if ($description !== null)
                    <dock:description :id="$dockField->descriptionId()">{{ $description }}</dock:description>
                @endif
                <dock:error :id="$dockField->errorId()" :message="$dockField->error()" class="mt-1" />
            </div>
        </div>
        BLADE;
}
