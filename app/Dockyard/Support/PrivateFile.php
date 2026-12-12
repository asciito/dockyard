<?php

namespace App\Dockyard\Support;

use RuntimeException;

/**
 * Writes state files readable by the user only: registry,
 * composes, overrides, credentials and logs often carry secrets. The file is
 * created with its final permissions, with no window in which it is open to
 * other users.
 *
 * The umask is restricted only during the write and then restored. A
 * process-wide umask would also reach the programs Dockyard starts, such as
 * the user's editor, and every file the user then created there would be
 * private too.
 */
final class PrivateFile
{
    /**
     * Write $contents to $path, creating missing folders (0700). A file that
     * already exists keeps its permissions.
     */
    public static function put(string $path, string $contents): bool
    {
        return self::restricted(function () use ($path, $contents) {
            $directory = dirname($path);

            if (! is_dir($directory)) {
                @mkdir($directory, 0700, true);
            }

            return file_put_contents($path, $contents) !== false;
        });
    }

    /**
     * Create an empty file at $path, and its missing folders (0700), unless
     * the file exists already: then it is left as it is.
     */
    public static function create(string $path): void
    {
        self::restricted(function () use ($path): void {
            $directory = dirname($path);

            if (! is_dir($directory)) {
                @mkdir($directory, 0700, true);
            }

            if (! file_exists($path) && ! @touch($path)) {
                throw new RuntimeException("Could not create [{$path}].");
            }
        });
    }

    /**
     * Write $contents next to $path and move it into place, so nobody ever
     * reads a half-written file. The new file is readable by the user only,
     * even when the one it replaces was not.
     *
     * Not for a file a container mounts on its own (the Caddyfile, the shell
     * profile): the container keeps reading the file it mounted, so a new
     * one never reaches it. Those are written in place with put().
     */
    public static function replace(string $path, string $contents): void
    {
        $temporary = $path.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (! self::put($temporary, $contents) || ! @rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException("Could not write [{$path}].");
        }
    }

    /**
     * Keep only the last $bytes of the file at $path, from the first whole
     * line in them, when it is larger. Cut in place, so a process that
     * appends to it keeps writing to the same file. A missing file is left
     * missing.
     */
    public static function keepTail(string $path, int $bytes): void
    {
        $size = @filesize($path);

        if ($size === false || $size <= $bytes) {
            return;
        }

        $handle = @fopen($path, 'r+');

        if ($handle === false) {
            return;
        }

        try {
            fseek($handle, $size - $bytes);
            $tail = (string) stream_get_contents($handle);
            $newline = strpos($tail, "\n");
            $tail = $newline === false ? '' : substr($tail, $newline + 1);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $tail);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private static function restricted(callable $write): mixed
    {
        $umask = umask(0077);

        try {
            return $write();
        } finally {
            umask($umask);
        }
    }
}
