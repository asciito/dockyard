<?php

namespace Tests\Support;

/**
 * A stream wrapper for a file that another process deletes after the check
 * and before the read: it looks present until it is opened, which then
 * fails because it is gone.
 */
class VanishingFiles
{
    /** @var array<int, string> */
    public static array $opened = [];

    public $context;

    public static function reset(): void
    {
        self::$opened = [];
    }

    /**
     * @return array<string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        if (in_array($path, self::$opened, true)) {
            return false;
        }

        return ['mode' => 0100600, 'size' => 2, 'mtime' => 0, 'atime' => 0, 'ctime' => 0];
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$opened[] = $path;

        return false;
    }
}
