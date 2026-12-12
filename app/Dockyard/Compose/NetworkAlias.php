<?php

namespace App\Dockyard\Compose;

/**
 * The alias a project's extra service gets on the shared network:
 * `<alias>-<suffix>`, where the suffix is a `dockyard.host` label or the
 * name of a `dockyard.vite` service. Caddy and the thumbnail capture
 * resolve it as a DNS label, which holds at most 63 characters, so a
 * longer one is cut and ends with a short hash of the whole alias instead.
 * The alias is internal: the subdomain the user sees does not change.
 */
final class NetworkAlias
{
    private const MAX_LENGTH = 63;

    /** Hex digits of an xxh32 hash. */
    private const HASH_LENGTH = 8;

    public static function of(string $alias, string $suffix): string
    {
        $full = "{$alias}-{$suffix}";

        if (strlen($full) <= self::MAX_LENGTH) {
            return $full;
        }

        $kept = rtrim(substr($full, 0, self::MAX_LENGTH - self::HASH_LENGTH - 1), '-');
        $hash = hash('xxh32', $full);

        return "{$kept}-{$hash}";
    }
}
