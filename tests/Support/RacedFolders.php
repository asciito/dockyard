<?php

namespace Tests\Support;

/**
 * A stream wrapper for a folder that another process creates after the
 * check and before the mkdir: it looks missing until mkdir is called, which
 * then fails because the folder exists.
 */
class RacedFolders
{
    /** @var array<int, string> */
    public static array $created = [];

    public $context;

    public static function reset(): void
    {
        self::$created = [];
    }

    /**
     * @return array<string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        if (! in_array($path, self::$created, true)) {
            return false;
        }

        return ['mode' => 040700, 'size' => 0, 'mtime' => 0, 'atime' => 0, 'ctime' => 0];
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        self::$created[] = $path;

        trigger_error('mkdir(): File exists', E_USER_WARNING);

        return false;
    }
}
