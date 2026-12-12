<?php

namespace App\Dockyard\Detection;

/**
 * The frameworks ProjectDetector recognizes. The value is the key kept in
 * DetectedStack::$framework.
 */
enum Framework: string
{
    case Laravel = 'laravel';
    case WordPress = 'wordpress';
    case Vite = 'vite';

    public function label(): string
    {
        return match ($this) {
            self::Laravel => 'Laravel',
            self::WordPress => 'WordPress',
            self::Vite => 'Vite',
        };
    }

    /**
     * The port the framework's server usually listens on.
     */
    public function port(): int
    {
        return match ($this) {
            self::Laravel, self::WordPress => 80,
            self::Vite => 5173,
        };
    }

    /**
     * Hex color of the framework's badge.
     */
    public function color(): string
    {
        return match ($this) {
            self::Laravel => '#ff2d20',
            self::WordPress => '#21759b',
            self::Vite => '#646cff',
        };
    }
}
