<?php

namespace App\View\Components\Dock;

use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;

/**
 * What input, textarea and select share: the look of a form field
 * (docs/diseno/componentes.md#formularios) and the split of attributes.
 *
 * `class` and `style` go to the root, which only places the control; every
 * other attribute (`wire:model`, `name`, `readonly`, `x-*`…) goes to the
 * native element. Inside a <dock:field> the native element connects to the
 * field's label, description and error; inside a <dock:input.group> the
 * border and the focus ring are the group's.
 */
abstract class TextControl extends Component
{
    /**
     * Classes of every text control, standalone or in a group.
     */
    private const COMMON = 'block w-full min-w-0 text-ink placeholder:text-muted transition-colors duration-(--duration-fast) motion-reduce:transition-none disabled:cursor-default disabled:opacity-(--opacity-disabled)';

    /**
     * A standalone control draws its own border and focus ring.
     */
    private const STANDALONE = 'rounded-lg border border-strong bg-surface focus-visible:focus-ring aria-invalid:border-danger';

    /**
     * Inside a group the border, the ring and the background belong to the
     * group: a square input background would cover its rounded corners.
     */
    private const GROUPED = 'h-full rounded-none bg-transparent focus-visible:outline-none';

    /**
     * Read-only fields look sunken. Not for <select>: it always matches :read-only.
     */
    protected const READ_ONLY = 'read-only:border-subtle read-only:bg-surface-sunken';

    /**
     * The sizes a text control takes (ControlSize).
     */
    private const SIZES = ['sm', 'md'];

    /**
     * Classes of this kind of control on top of the shared ones.
     */
    abstract protected function ownClasses(bool $grouped): string;

    protected function ensureSize(string $size): void
    {
        if (! in_array($size, self::SIZES, true)) {
            throw new InvalidArgumentException("Unknown size [{$size}]. Use sm or md.");
        }
    }

    public function rootAttributes(?InputGroupContext $group = null): ComponentAttributeBag
    {
        $placement = $group === null ? 'relative w-full' : 'relative min-w-0 flex-1 self-stretch';

        return $this->attributes->only(['class', 'style'])->class($placement);
    }

    public function nativeAttributes(?FieldContext $field, ?InputGroupContext $group = null): ComponentAttributeBag
    {
        $native = $this->attributes->except(['class', 'style']);
        $id = ControlId::of($native);
        $connection = ['id' => $id];
        $describedBy = [];

        if ($group !== null) {
            $describedBy[] = $group->connect($id, $this->controlSize());
        }

        if ($field !== null) {
            $connection = $field->connect($native->merge(['id' => $id]), $describedBy);
        } elseif ($describedBy !== []) {
            $connection['aria-describedby'] = implode(' ', $describedBy);
        }

        return $native->merge($connection)->class($this->classes($group !== null));
    }

    protected function controlSize(): string
    {
        return 'md';
    }

    /**
     * The text style: monospaced for paths, slugs and ports.
     */
    protected function textClass(bool $mono): string
    {
        return $mono ? 'font-mono text-code-inline' : 'text-body';
    }

    protected function heightClass(): string
    {
        return ControlSize::from($this->controlSize())->heightClass();
    }

    private function classes(bool $grouped): string
    {
        $classes = [self::COMMON, $grouped ? self::GROUPED : self::STANDALONE, $this->ownClasses($grouped)];

        return implode(' ', $classes);
    }
}
