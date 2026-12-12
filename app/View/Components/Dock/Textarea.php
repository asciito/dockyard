<?php

namespace App\View\Components\Dock;

use Closure;

/**
 * Multi-line text: a native <textarea> that only grows vertically.
 */
class Textarea extends TextControl
{
    public function __construct(
        public int $rows = 4,
        public bool $mono = false,
    ) {}

    protected function ownClasses(bool $grouped): string
    {
        return implode(' ', [self::READ_ONLY, $this->textClass($this->mono), 'resize-y px-3 py-2']);
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            @aware(['dockField' => null])
            <div {{ $rootAttributes() }}>
                <textarea rows="{{ $rows }}" {{ $nativeAttributes($dockField) }}>{{ $slot }}</textarea>
            </div>
            BLADE;
    }
}
