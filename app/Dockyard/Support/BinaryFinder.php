<?php

namespace App\Dockyard\Support;

/**
 * Finds a command-line tool by name. Desktop apps don't inherit the user's
 * shell PATH, so the configured search paths come first and the PATH of
 * the process only when asked.
 *
 * Symfony's ExecutableFinder is not used: it searches PATH before the
 * extra folders and may start a shell (`command -v`) as a last resort.
 */
final class BinaryFinder
{
    /** Folders of the system tools, added after the search paths to the PATH of the processes Dockyard starts. */
    public const SYSTEM_PATH = ['/usr/bin', '/bin', '/usr/sbin', '/sbin'];

    /**
     * The first executable $name in $directories, then in the PATH of this
     * process when $withPath, or null when there is none.
     *
     * @param  list<string>  $directories
     */
    public static function find(string $name, array $directories, bool $withPath = false): ?string
    {
        if ($withPath) {
            $directories = [...$directories, ...explode(PATH_SEPARATOR, (string) getenv('PATH'))];
        }

        foreach ($directories as $directory) {
            $candidate = rtrim($directory, '/').'/'.$name;

            if ($directory !== '' && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
