<?php

namespace App\Dockyard\Support;

use RuntimeException;

/**
 * The one place that finds the user's home folder and the Dockyard home
 * inside it. Without a home it fails: falling back to a shared folder such
 * as /tmp would let another local user create the Dockyard home first and
 * decide its registry, overrides and Caddy sites.
 */
final class HomeDirectory
{
    /**
     * The user's home folder: HOME, or the account's entry when the process
     * runs without it (`php artisan serve` strips it). The account lookup
     * needs posix, which the bundled PHP carries.
     */
    public static function user(): string
    {
        $account = function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? null) : null;

        return self::choose(getenv('HOME') ?: ($_SERVER['HOME'] ?? null), $account);
    }

    /**
     * The Dockyard home: DOCKYARD_HOME (config `dockyard.home`) or
     * `~/.dockyard`.
     */
    public static function dockyard(): string
    {
        $configured = config('dockyard.home');

        if (! filled($configured)) {
            return self::user().'/.dockyard';
        }

        if (! str_starts_with($configured, '/')) {
            throw new RuntimeException("DOCKYARD_HOME [{$configured}] must be an absolute path.");
        }

        return rtrim($configured, '/');
    }

    /**
     * The home from the environment, else the one of the account; only an
     * absolute path counts.
     */
    public static function choose(mixed $environment, ?string $account): string
    {
        foreach ([$environment, $account] as $home) {
            if (is_string($home) && str_starts_with($home, '/') && rtrim($home, '/') !== '') {
                return rtrim($home, '/');
            }
        }

        throw new RuntimeException("Could not find the user's home folder. Set HOME, or DOCKYARD_HOME to choose where Dockyard keeps its state.");
    }

    /**
     * Expand a leading `~` to the user's home.
     */
    public static function expand(string $path): string
    {
        if ($path === '~' || str_starts_with($path, '~/')) {
            return self::user().substr($path, 1);
        }

        return $path;
    }
}
