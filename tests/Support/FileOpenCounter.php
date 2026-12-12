<?php

namespace Tests\Support;

use Closure;

/**
 * Counts the files PHP opens while it is installed as the `file://` stream
 * wrapper: every fopen(), file_get_contents(), file() or flock() target,
 * and every opendir(). Each call is handed to the native wrapper, so
 * nothing else changes. Files inside the repository (classes, compiled
 * views) are left out: what counts is the Dockyard home and the project
 * folders. glob() and SQLite do not go through stream wrappers, so they
 * are not counted.
 *
 * PHP creates one instance per open file or directory.
 */
final class FileOpenCounter
{
    /** @var resource|null set by PHP */
    public $context;

    /** @var resource|null */
    private $handle;

    /** @var list<string> */
    private static array $opened = [];

    /** @var list<string> */
    private static array $ignored = [];

    /**
     * Count the files $callback opens and return their paths, in order.
     *
     * @return list<string>
     */
    public static function during(Closure $callback): array
    {
        self::$opened = [];
        self::$ignored = array_unique([base_path().'/', realpath(base_path()).'/']);

        self::install();

        try {
            $callback();
        } finally {
            stream_wrapper_restore('file');
        }

        return self::$opened;
    }

    private static function install(): void
    {
        stream_wrapper_unregister('file');
        stream_wrapper_register('file', self::class);
    }

    /**
     * Run $call with the native wrapper back in place.
     */
    private static function native(Closure $call): mixed
    {
        stream_wrapper_restore('file');

        try {
            return $call();
        } finally {
            self::install();
        }
    }

    private static function record(string $path): void
    {
        $path = str_starts_with($path, 'file://') ? substr($path, 7) : $path;

        foreach (self::$ignored as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return;
            }
        }

        self::$opened[] = $path;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        $usePath = (bool) ($options & STREAM_USE_PATH);

        $handle = self::native(fn () => $this->context
            ? @fopen($path, $mode, $usePath, $this->context)
            : @fopen($path, $mode, $usePath));

        if ($handle === false) {
            return false;
        }

        $this->handle = $handle;
        self::record($path);

        if ($usePath) {
            $openedPath = stream_get_meta_data($handle)['uri'] ?? $path;
        }

        return true;
    }

    public function stream_read(int $count): string|false
    {
        return fread($this->handle, $count);
    }

    public function stream_write(string $data): int|false
    {
        return fwrite($this->handle, $data);
    }

    public function stream_close(): void
    {
        fclose($this->handle);
    }

    public function stream_eof(): bool
    {
        return feof($this->handle);
    }

    public function stream_flush(): bool
    {
        return fflush($this->handle);
    }

    public function stream_lock(int $operation): bool
    {
        return $operation === 0 ? false : flock($this->handle, $operation);
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        return fseek($this->handle, $offset, $whence) === 0;
    }

    public function stream_tell(): int|false
    {
        return ftell($this->handle);
    }

    /**
     * @return array<int|string, int>|false
     */
    public function stream_stat(): array|false
    {
        return fstat($this->handle);
    }

    public function stream_truncate(int $size): bool
    {
        return ftruncate($this->handle, $size);
    }

    public function stream_set_option(int $option, int $arg1, ?int $arg2): bool
    {
        return match ($option) {
            STREAM_OPTION_BLOCKING => stream_set_blocking($this->handle, (bool) $arg1),
            STREAM_OPTION_READ_TIMEOUT => stream_set_timeout($this->handle, $arg1, (int) $arg2),
            STREAM_OPTION_WRITE_BUFFER => stream_set_write_buffer($this->handle, (int) $arg2) === 0,
            default => false,
        };
    }

    /**
     * @return resource|false
     */
    public function stream_cast(int $castAs)
    {
        return $this->handle ?? false;
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        return self::native(fn () => match ($option) {
            STREAM_META_TOUCH => @touch($path, ...array_values((array) $value)),
            STREAM_META_OWNER_NAME, STREAM_META_OWNER => @chown($path, $value),
            STREAM_META_GROUP_NAME, STREAM_META_GROUP => @chgrp($path, $value),
            STREAM_META_ACCESS => @chmod($path, $value),
            default => false,
        });
    }

    /**
     * @return array<int|string, int>|false
     */
    public function url_stat(string $path, int $flags): array|false
    {
        return self::native(fn () => $flags & STREAM_URL_STAT_LINK ? @lstat($path) : @stat($path));
    }

    public function unlink(string $path): bool
    {
        return self::native(fn () => @unlink($path));
    }

    public function rename(string $from, string $to): bool
    {
        return self::native(fn () => @rename($from, $to));
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        return self::native(fn () => @mkdir($path, $mode, (bool) ($options & STREAM_MKDIR_RECURSIVE)));
    }

    public function rmdir(string $path, int $options): bool
    {
        return self::native(fn () => @rmdir($path));
    }

    public function dir_opendir(string $path, int $options): bool
    {
        $handle = self::native(fn () => @opendir($path));

        if ($handle === false) {
            return false;
        }

        $this->handle = $handle;
        self::record($path);

        return true;
    }

    public function dir_readdir(): string|false
    {
        return readdir($this->handle);
    }

    public function dir_rewinddir(): bool
    {
        rewinddir($this->handle);

        return true;
    }

    public function dir_closedir(): bool
    {
        closedir($this->handle);

        return true;
    }
}
