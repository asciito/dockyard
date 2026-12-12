<?php

namespace Tests\Support;

/**
 * A stream wrapper for a folder shared with another process that sets aside
 * a damaged copy of the same file at the same time: every name looks free
 * when checked, and the other process takes `.damaged` right after.
 */
class RacedSetAside
{
    /** @var array<string, string> */
    public static array $files = [];

    public $context;

    private string $path;

    private int $position = 0;

    /**
     * @return array<string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        if (str_contains($path, '.damaged') || ! array_key_exists($path, self::$files)) {
            return false;
        }

        return ['mode' => 0100600, 'size' => strlen(self::$files[$path]), 'mtime' => 0, 'atime' => 0, 'ctime' => 0];
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        if (str_starts_with($mode, 'x')) {
            if (array_key_exists($path, self::$files)) {
                return false;
            }

            self::$files[$path] = '';
        } elseif (! array_key_exists($path, self::$files)) {
            return false;
        }

        $this->path = $path;

        return true;
    }

    public function stream_read(int $count): string
    {
        $chunk = substr(self::$files[$this->path], $this->position, $count);
        $this->position += strlen($chunk);

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$files[$this->path]);
    }

    /**
     * @return array<string, int>
     */
    public function stream_stat(): array
    {
        return ['mode' => 0100600, 'size' => strlen(self::$files[$this->path])];
    }

    public function stream_set_option(int $option, int $first, ?int $second): bool
    {
        return false;
    }

    public function stream_close(): void {}

    public function rename(string $from, string $to): bool
    {
        self::$files[$to] = self::$files[$from];
        unset(self::$files[$from]);

        return true;
    }

    public function unlink(string $path): bool
    {
        unset(self::$files[$path]);

        return true;
    }
}
