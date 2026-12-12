<?php

namespace App\View;

use App\Dockyard\Support\HomeDirectory;

/**
 * Shortens the user's home folder to `~` in anything the UI displays (paths,
 * generated files, logs), so screens and code sent to the highlighter never
 * carry the full path or the account name. Values used to act on files keep
 * the real path.
 */
class PathMask
{
    private static ?string $home = null;

    public static function mask(string $text): string
    {
        $home = self::home();

        if ($home === '' || $home === '/') {
            return $text;
        }

        return (string) preg_replace('#'.preg_quote($home, '#').'(?=/|\b|$)#', '~', $text);
    }

    /**
     * The home folder, resolved even when the server strips HOME from the
     * environment (e.g. `php artisan serve`).
     */
    public static function home(): string
    {
        if (self::$home !== null) {
            return self::$home;
        }

        return self::$home = HomeDirectory::user();
    }

    /**
     * Override the resolved home (tests).
     */
    public static function useHome(?string $home): void
    {
        self::$home = $home === null ? null : rtrim($home, '/');
    }
}
