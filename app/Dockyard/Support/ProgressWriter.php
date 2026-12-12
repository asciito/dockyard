<?php

namespace App\Dockyard\Support;

use Closure;

/**
 * Sends progress messages to an optional callback (the console, an
 * operation's log), so callers never check whether there is one.
 */
final class ProgressWriter
{
    private function __construct(private readonly ?Closure $output) {}

    public static function to(?callable $output): self
    {
        return new self($output === null ? null : $output(...));
    }

    /**
     * Adapt a progress callback that takes the text to the callback a
     * process expects (type and text), or null when there is none.
     *
     * @param  (callable(string): mixed)|null  $output
     * @return (callable(string, string): mixed)|null
     */
    public static function forProcess(?callable $output): ?callable
    {
        if ($output === null) {
            return null;
        }

        return fn (string $type, string $text) => $output($text);
    }

    /**
     * Write $message as a line of its own.
     */
    public function line(string $message): void
    {
        $this->write($message."\n");
    }

    /**
     * Write $text as it is, such as the output of a command.
     */
    public function write(string $text): void
    {
        if ($this->output !== null) {
            ($this->output)($text);
        }
    }
}
