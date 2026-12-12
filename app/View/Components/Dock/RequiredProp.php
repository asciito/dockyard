<?php

namespace App\View\Components\Dock;

use InvalidArgumentException;

/**
 * A prop the component cannot render without.
 *
 * Every component, class or anonymous, declares such a prop with a null
 * default and passes it through here first: one left out or given as null
 * fails the render with the same `InvalidArgumentException` and the same
 * message, instead of an undefined variable, a container error or a
 * component drawn half empty.
 */
final class RequiredProp
{
    /**
     * The prop's value, or an exception when it is missing.
     *
     * @template TValue
     *
     * @param  string  $component  the component as the message names it (`A confirm modal`)
     * @param  string  $prop  the prop's name in Blade
     * @param  TValue|null  $value
     * @return TValue
     *
     * @throws InvalidArgumentException
     */
    public static function of(string $component, string $prop, mixed $value): mixed
    {
        return $value ?? throw new InvalidArgumentException("{$component} needs [{$prop}].");
    }
}
