<?php

namespace App\View\Components\Dock;

use Closure;
use Illuminate\View\ComponentAttributeBag;

/**
 * What a <dock:radio.group> shares with its radios, through `@aware`.
 *
 * Every radio gets the group's `name`, so the browser treats them as one
 * group (arrow keys move the choice), and the group's `wire:model` or
 * `x-model`, which bind native radios one by one.
 *
 * Blade sets a component's attributes after building it, so the group's
 * attributes are read when the first radio asks, not before.
 */
final class RadioGroupContext
{
    private ?string $name = null;

    /**
     * @param  Closure(): ComponentAttributeBag  $attributes
     */
    public function __construct(
        public readonly string $variant,
        public readonly string $size,
        private readonly Closure $attributes,
    ) {}

    public function name(): string
    {
        if ($this->name !== null) {
            return $this->name;
        }

        $name = $this->attributes()->get('name');

        if (is_string($name) && $name !== '') {
            return $this->name = $name;
        }

        return $this->name = ControlId::binding($this->attributes()) ?? ControlId::random();
    }

    /**
     * The id of one radio, from the group's name and the radio's value.
     */
    public function radioId(string $value): string
    {
        return ControlId::derive($this->name(), value: $value);
    }

    /**
     * The group's bindings, which go on every radio.
     *
     * @return array<string, mixed>
     */
    public function bindings(): array
    {
        return $this->attributes()->whereStartsWith(['wire:model', 'x-model'])->getAttributes();
    }

    private function attributes(): ComponentAttributeBag
    {
        return ($this->attributes)();
    }
}
