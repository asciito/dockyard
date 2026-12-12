<?php

namespace App\Dockyard\Support;

/**
 * Picks the first name nobody uses yet: $base, or `<base>-1`, `<base>-2`…
 */
final class FreeName
{
    /**
     * @param  callable(string): bool  $isTaken
     */
    public static function first(string $base, callable $isTaken): string
    {
        $name = $base;

        for ($n = 1; $isTaken($name); $n++) {
            $name = "{$base}-{$n}";
        }

        return $name;
    }
}
