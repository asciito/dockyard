<?php

namespace App\Dockyard\Support;

/**
 * The user of this Mac who runs Dockyard, as Docker takes it: containers
 * that write in a project folder or its volumes run with the same ids, so
 * what they leave there is the user's.
 */
final class HostUser
{
    /**
     * This user's `uid:gid`; null when PHP cannot tell (no posix extension).
     */
    public static function ids(): ?string
    {
        if (! function_exists('posix_getuid') || ! function_exists('posix_getgid')) {
            return null;
        }

        return posix_getuid().':'.posix_getgid();
    }
}
