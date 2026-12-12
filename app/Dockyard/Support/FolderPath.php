<?php

namespace App\Dockyard\Support;

/**
 * One spelling per folder, so the registry can compare and index paths:
 * symbolic links resolved, no trailing slash and, on a file system that
 * ignores case (macOS by default), each part written as it is on disk.
 * realpath() alone keeps the case it is given: `/users/jane` and
 * `/Users/jane` would be two folders.
 */
final class FolderPath
{
    /**
     * $path as the registry stores it. A folder that does not exist keeps
     * its path as written, without the trailing slash.
     */
    public static function normalize(string $path): string
    {
        $real = realpath($path);

        if ($real === false) {
            return rtrim($path, '/');
        }

        return self::withCaseOnDisk($real);
    }

    /**
     * $path and each folder above it, from the deepest: the folders a
     * project registered at any of them would contain $path.
     *
     * @return list<string>
     */
    public static function withParents(string $path): array
    {
        $folders = [];

        for ($folder = $path; $folder !== '/' && $folder !== '' && $folder !== '.'; $folder = dirname($folder)) {
            $folders[] = $folder;
        }

        return $folders;
    }

    /**
     * Each part of the absolute $path as its parent folder lists it. A part
     * the listing has as written is kept; otherwise the one that differs
     * only in case is used.
     */
    private static function withCaseOnDisk(string $path): string
    {
        if ($path === '/') {
            return $path;
        }

        $result = '';

        foreach (explode('/', trim($path, '/')) as $part) {
            $result .= '/'.self::entryOnDisk($result === '' ? '/' : $result, $part);
        }

        return $result;
    }

    private static function entryOnDisk(string $folder, string $name): string
    {
        $entries = @scandir($folder);

        if ($entries === false || in_array($name, $entries, true)) {
            return $name;
        }

        foreach ($entries as $entry) {
            if (mb_strtolower($entry) === mb_strtolower($name)) {
                return $entry;
            }
        }

        return $name;
    }
}
