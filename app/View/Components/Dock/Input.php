<?php

namespace App\View\Components\Dock;

use Closure;
use InvalidArgumentException;

/**
 * A single-line text field: a native <input>. `readonly` is the native
 * attribute and makes it look sunken.
 */
class Input extends TextControl
{
    private const TYPES = ['text', 'number', 'password', 'url', 'search'];

    public function __construct(
        public string $type = 'text',
        public string $size = 'md',
        public ?string $icon = null,
        public bool $mono = false,
    ) {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Unknown input type [{$type}]. Use text, number, password, url or search.");
        }

        $this->ensureSize($size);
    }

    protected function controlSize(): string
    {
        return $this->size;
    }

    protected function ownClasses(bool $grouped): string
    {
        $classes = [
            self::READ_ONLY,
            $this->textClass($this->mono),
            $this->icon === null ? 'px-3' : 'ps-9 pe-3',
        ];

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
                @if ($icon !== null)
                    <dock:icon :name="$icon" class="pointer-events-none absolute inset-y-0 start-3 my-auto text-muted" />
                @endif
                <input type="{{ $type }}" {{ $nativeAttributes($dockField, $dockInputGroup) }} />
            </div>
            BLADE;
    }
}
