<?php

namespace App\View\Components\Dock;

/**
 * The heights of the controls (h-control-*): the one place that turns a
 * `size` into its height, for buttons, text controls, input groups, tabs
 * and segmented radio groups. Each component says which sizes it takes.
 *
 * The class strings are whole so that Tailwind finds them in this file.
 */
enum ControlSize: string
{
    case Xs = 'xs';
    case Sm = 'sm';
    case Md = 'md';

    public function heightClass(): string
    {
        return match ($this) {
            self::Xs => 'h-control-xs',
            self::Sm => 'h-control-sm',
            self::Md => 'h-control-md',
        };
    }

    /**
     * Width and height, for a square control.
     */
    public function squareClass(): string
    {
        return match ($this) {
            self::Xs => 'size-control-xs',
            self::Sm => 'size-control-sm',
            self::Md => 'size-control-md',
        };
    }
}
