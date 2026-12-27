<?php

namespace App\View\Components\Dock;

use Closure;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * The tab list of a <dock:tab.group>: the WAI-ARIA tabs pattern. Only the
 * selected tab is in the Tab order; the arrow keys, Home and End move to
 * another tab and select it.
 *
 * `default` underlines the selected tab; `segmented` joins them like the
 * segmented radio group, for side panels. Both scroll sideways when the tabs
 * do not fit, so the focus ring goes inside the tab: the list would clip it. A
 * segmented list has a fixed height, without room for a scroll bar.
 */
class Tabs extends Component
{
    private const LISTS = [
        'default' => 'flex overflow-x-auto border-b border-subtle',
        'segmented' => 'flex scrollbar-none gap-0.5 overflow-x-auto rounded-lg bg-surface-sunken p-0.5',
    ];

    private const TABS = [
        'default' => [
            'relative px-3 hover:text-ink aria-selected:text-ink focus-visible:focus-ring-inset',
            'after:absolute after:inset-x-0 after:bottom-0 after:h-0.5 after:rounded-full aria-selected:after:bg-accent',
        ],
        'segmented' => [
            'flex-1 justify-center rounded-md px-3 focus-visible:focus-ring-inset',
            'aria-selected:bg-surface aria-selected:text-ink aria-selected:shadow-xs not-aria-selected:hover:bg-hover',
        ],
    ];

    /**
     * Type for each size. A default tab takes the size's height (ControlSize);
     * a segmented list takes it, so its tabs sit inside its padding.
     */
    private const TEXT = [
        'sm' => 'text-small',
        'md' => 'text-body',
    ];

    /**
     * Classes of every <dock:tab> in the list, read through `@aware`.
     */
    public string $dockTabClasses;

    public function __construct(
        public string $variant = 'default',
        public string $size = 'md',
        public ?string $label = null,
    ) {
        if (! array_key_exists($variant, self::LISTS)) {
            throw new InvalidArgumentException("Unknown tabs variant [{$variant}]. Use default or segmented.");
        }

        if (! array_key_exists($size, self::TEXT)) {
            throw new InvalidArgumentException("Unknown tabs size [{$size}]. Use sm or md.");
        }

        $this->dockTabClasses = $this->tabClasses();
    }

    public function listClasses(): string
    {
        $classes = self::LISTS[$this->variant];

        if ($this->variant === 'segmented') {
            $classes .= ' '.ControlSize::from($this->size)->heightClass();
        }

        return $classes;
    }

    private function tabClasses(): string
    {
        $classes = [
            'flex shrink-0 cursor-pointer items-center gap-1.5 font-medium whitespace-nowrap text-muted',
            'transition-colors duration-(--duration-fast) motion-reduce:transition-none',
            'disabled:cursor-default disabled:opacity-(--opacity-disabled)',
            self::TEXT[$this->size],
            ...self::TABS[$this->variant],
        ];

        if ($this->variant === 'default') {
            $classes[] = ControlSize::from($this->size)->heightClass();
        }

        return implode(' ', $classes);
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <div
                {{ $attributes->merge(['aria-label' => $label])->class($listClasses()) }}
                role="tablist"
                x-on:keydown="moveTabFocus($event)"
            >{{ $slot }}</div>
            BLADE;
    }
}
