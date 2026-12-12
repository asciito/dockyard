<?php

namespace App\Dockyard\Support;

use RuntimeException;

/**
 * The encryption key of this installation. The bundle
 * carries no APP_KEY, so every installation creates its own in the Dockyard
 * home the first time it runs, readable by the user only; the app and the
 * CLI then read the same one.
 */
final class AppKey
{
    /**
     * The key stored in $file, created first if it does not exist.
     */
    public static function load(string $file): string
    {
        if (! is_file($file)) {
            self::create($file);
        }

        $key = trim((string) @file_get_contents($file));

        if (! self::isValid($key)) {
            throw new RuntimeException("[{$file}] does not hold a valid app key. Delete it and Dockyard creates a new one (the app's open sessions end).");
        }

        return $key;
    }

    /**
     * A key for AES-256-CBC, the cipher in config/app.php.
     */
    public static function isValid(string $key): bool
    {
        return str_starts_with($key, 'base64:')
            && strlen((string) base64_decode(substr($key, 7), true)) === 32;
    }

    /**
     * Write a new key with its final permissions to a temporary file and link
     * it into place. The link fails when another process (the CLI, an
     * operation) created the key first, and both then use that one.
     */
    private static function create(string $file): void
    {
        $directory = dirname($file);

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException("Could not create the folder [{$directory}] for the app key.");
        }

        $temporary = $file.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (! PrivateFile::put($temporary, 'base64:'.base64_encode(random_bytes(32))."\n")) {
            throw new RuntimeException("Could not write the app key to [{$directory}].");
        }

        @link($temporary, $file);
        @unlink($temporary);

        if (! is_file($file)) {
            throw new RuntimeException("Could not create the app key [{$file}].");
        }
    }
}
