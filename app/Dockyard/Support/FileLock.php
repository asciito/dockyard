<?php

namespace App\Dockyard\Support;

use Illuminate\Support\Sleep;

/**
 * An exclusive lock on a file (`flock`), held by the process that took it.
 * The system frees it when that process and the processes it passed the
 * lock on to end, however they end: unlike a PID, a lock cannot outlive
 * them or be mistaken for another one after a restart. Laravel's cache
 * locks expire after a time instead, so they cannot tell a long task
 * from a dead one.
 *
 * The lock belongs to the open file, not to the process: a second FileLock
 * on the same path in the same process is refused too.
 */
final class FileLock
{
    private const RETRY_MILLISECONDS = 50;

    /**
     * @param  resource|null  $handle
     */
    private function __construct(private mixed $handle) {}

    /**
     * Take the lock on $path, creating the file (0600) when it is missing.
     * Waits up to $waitMilliseconds for another holder to let it go; null
     * when it is still held after that.
     *
     * The processes this one starts while it holds the lock inherit the
     * open file, and with it the lock, which then lasts until they end
     * too: a daemon started under it would keep it for good. With
     * $inherited false they do not (close-on-exec): the lock ends with
     * this process even if a child outlives it.
     *
     * The file starts empty for each holder: what an earlier holder wrote
     * in it (write()) does not stay behind for holder() to read.
     */
    public static function acquire(string $path, int $waitMilliseconds = 0, bool $inherited = true): ?self
    {
        PrivateFile::create($path);
        $handle = @fopen($path, $inherited ? 'r+' : 'r+e');

        if ($handle === false) {
            return null;
        }

        $deadline = now()->addMilliseconds($waitMilliseconds);

        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                fclose($handle);

                return null;
            }

            Sleep::for(self::RETRY_MILLISECONDS)->milliseconds();
        }

        ftruncate($handle, 0);

        return new self($handle);
    }

    /**
     * What the process that holds the lock on $path wrote in its file
     * (write()), or null when nobody holds it.
     */
    public static function holder(string $path): ?string
    {
        $handle = is_file($path) ? @fopen($path, 'r') : false;

        if ($handle === false) {
            return null;
        }

        try {
            return flock($handle, LOCK_SH | LOCK_NB) ? null : (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Write $contents in the file of the lock, for holder() to read, in
     * place of what it held.
     */
    public function write(string $contents): void
    {
        if ($this->handle === null) {
            return;
        }

        ftruncate($this->handle, 0);
        rewind($this->handle);
        fwrite($this->handle, $contents);
        fflush($this->handle);
    }

    /**
     * Whether some process holds the lock on $path. It never creates the
     * file: without one, nobody holds it. The check takes a shared lock for
     * an instant, so two checks never get in each other's way.
     */
    public static function isHeld(string $path): bool
    {
        return self::holder($path) !== null;
    }

    /**
     * Leave the lock to the processes this one started while it held it: it
     * lasts until they end. Without one that inherited it (see acquire()),
     * it is let go.
     */
    public function handOver(): void
    {
        if ($this->handle !== null) {
            fclose($this->handle);
            $this->handle = null;
        }
    }

    /**
     * Let the lock go. Calling it again does nothing.
     */
    public function release(): void
    {
        if ($this->handle === null) {
            return;
        }

        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }

    public function __destruct()
    {
        $this->release();
    }
}
