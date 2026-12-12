<?php

namespace Tests\Support;

/**
 * A stream wrapper for a file that is there but cannot be opened, as when
 * its permissions do not let Dockyard read it.
 */
class UnreadableFiles
{
    public $context;

    /**
     * @return array<string, int>
     */
    public function url_stat(string $path, int $flags): array
    {
        return ['mode' => 0100000, 'size' => 2, 'mtime' => 0, 'atime' => 0, 'ctime' => 0];
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return false;
    }
}
