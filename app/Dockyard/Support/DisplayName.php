<?php

namespace App\Dockyard\Support;

/**
 * The name a person gives a project. It ends up inside generated files (the
 * Caddyfile and the commented templates), so it never carries what could end
 * a line or escape a quote there.
 */
final class DisplayName
{
    /**
     * Turn line breaks and other control characters into spaces, drop
     * backslashes and collapse the spaces left over.
     */
    public static function clean(string $value): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = str_replace('\\', '', $value);
        $value = (string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $value);
        $value = (string) preg_replace('/ {2,}/', ' ', $value);

        return trim($value);
    }
}
