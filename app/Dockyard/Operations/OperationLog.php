<?php

namespace App\Dockyard\Operations;

use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;

/**
 * The logs of the operations, ~/.dockyard/logs/<file>.log: the line with
 * the time and the label, then the output of the process that runs it.
 */
class OperationLog
{
    /** How much of a log tail() reads at a time, from its end. */
    private const CHUNK_BYTES = 65536;

    /**
     * The most bytes tail() reads from the end of a log, however few line
     * breaks it has (a progress bar redraws one line for megabytes). 1 MiB is
     * far above the 400 lines of text the windows show. When the cap cuts
     * inside a line, that partial line is kept, as the whole log would be a
     * single line otherwise.
     */
    private const MAX_BYTES = 1048576;

    public function __construct(
        private readonly Paths $paths,
    ) {}

    /**
     * The path of the operation's log.
     */
    public function file(OperationKey $key): string
    {
        return $this->paths->log($key->fileName());
    }

    /**
     * Start the operation's log afresh with a line with the time and $label.
     */
    public function start(OperationKey $key, OperationLabel $label): void
    {
        $this->paths->ensure();
        PrivateFile::put($this->file($key), '['.now()->format('H:i:s')."] {$label->value}\n");
    }

    /**
     * Add a line with the time and $text at the end of the operation's log.
     */
    public function append(OperationKey $key, string $text): void
    {
        $file = $this->file($key);
        PrivateFile::create($file);
        file_put_contents($file, '['.now()->format('H:i:s')."] {$text}\n", FILE_APPEND);
    }

    /**
     * The last $lines lines of the operation's log, or an empty string when
     * it has none.
     */
    public function lastLines(OperationKey $key, int $lines = 400): string
    {
        $file = $this->file($key);

        if (! is_file($file)) {
            return '';
        }

        $all = explode("\n", rtrim($this->tail($file, $lines)));

        return implode("\n", array_slice($all, -$lines));
    }

    /**
     * Delete the operation's log.
     */
    public function forget(OperationKey $key): void
    {
        @unlink($this->file($key));
    }

    /**
     * The end of $file with at least $lines whole lines, or all of it when
     * it has fewer, and never more than MAX_BYTES. A log can reach
     * megabytes (an image pull, a build), and the windows show it on every
     * poll: reading it whole took time and memory in proportion. It is read
     * backwards, a chunk at a time. When the cap cuts the log, the text
     * starts on a whole character.
     */
    private function tail(string $file, int $lines): string
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            return '';
        }

        try {
            fseek($handle, 0, SEEK_END);
            $position = (int) ftell($handle);
            $tail = '';

            // One line break more than $lines: the first line read may be cut.
            while (
                $position > 0
                && strlen($tail) < self::MAX_BYTES
                && substr_count(rtrim($tail), "\n") < $lines
            ) {
                $length = min(self::CHUNK_BYTES, $position, self::MAX_BYTES - strlen($tail));
                $position -= $length;

                // fread() may return less than asked; this reads the whole chunk.
                $tail = stream_get_contents($handle, $length, $position).$tail;
            }

            if ($position > 0 && strlen($tail) >= self::MAX_BYTES) {
                return ltrim($tail, "\x80..\xBF");
            }

            return $tail;
        } finally {
            fclose($handle);
        }
    }
}
