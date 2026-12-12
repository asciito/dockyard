<?php

namespace App\Dockyard\Support;

use RuntimeException;

/**
 * Reads a file that may not be there, such as one the app, the supervisor or
 * the CLI can delete while another of them is reading it.
 */
final class OptionalFile
{
    /**
     * The contents of $path, or null when it is missing, also when another
     * process deletes it between the check and the read. An empty file reads
     * as ''. A file that is there but cannot be read throws.
     *
     * @throws RuntimeException
     */
    public static function read(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $contents = @file_get_contents($path);

        if ($contents !== false) {
            return $contents;
        }

        clearstatcache(true, $path);

        if (! is_file($path)) {
            return null;
        }

        throw new RuntimeException("Could not read [{$path}].");
    }
}
