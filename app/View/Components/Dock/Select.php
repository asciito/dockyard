<?php

namespace App\View\Components\Dock;

use Closure;

/**
 * A drop-down list: the system's native <select>, which already works with
 * the keyboard and screen readers. The options are native <option> elements
 * in the slot. `placeholder` adds an empty first option that cannot be chosen.
 */
class Select extends TextControl
{
    public function __construct(
        public ?string $placeholder = null,
    ) {}

    protected function ownClasses(bool $grouped): string
    {
        // The placeholder option is the only one both disabled and chosen.
        $classes = ['cursor-pointer appearance-none ps-3 pe-9 text-body has-[option:checked:disabled]:text-muted'];

        if (! $grouped) {
            $classes[] = $this->heightClass();
        }

        return implode(' ', $classes);
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            @aware(['dockField' => null, 'dockInputGroup' => null])
            <div {{ $rootAttributes($dockInputGroup) }}>
                <select {{ $nativeAttributes($dockField, $dockInputGroup) }}>
                    @if ($placeholder !== null)
                        <option value="" disabled selected>{{ $placeholder }}</option>
                    @endif
                    {{ $slot }}
                </select>
                <dock:icon name="chevron-up-down" class="pointer-events-none absolute inset-y-0 end-3 my-auto text-muted" />
            </div>
            BLADE;
    }
}
