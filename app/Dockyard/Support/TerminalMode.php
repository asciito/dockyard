<?php

namespace App\Dockyard\Support;

/**
 * How a command run in a container talks to the user's terminal: whether it
 * reads the standard input (`-i` of docker) and whether it gets a
 * pseudo-terminal (`-t`). With neither flag, the CLI picks Attached or Piped
 * depending on whether it runs in a terminal.
 */
enum TerminalMode
{
    /**
     * `-it`: input and a pseudo-terminal. Shells and REPLs work, and
     * Compose keeps its colors and progress.
     */
    case Attached;

    /**
     * `-i`: input and output go through pipes (`docker compose exec -T`),
     * for scripts and when the CLI is not run from a terminal.
     */
    case Piped;

    /**
     * `-t`: a pseudo-terminal without input, for output that wants one
     * (colors, columns) from a command that reads nothing.
     */
    case TtyOnly;

    /**
     * `-d`: the command runs in the background, with neither input nor
     * terminal, and the CLI does not wait for it.
     */
    case Detached;

    /**
     * Whether the command gets a pseudo-terminal.
     */
    public function hasTty(): bool
    {
        return $this === self::Attached || $this === self::TtyOnly;
    }

    /**
     * Whether the command reads the standard input.
     */
    public function readsInput(): bool
    {
        return $this === self::Attached || $this === self::Piped;
    }

    /**
     * The flags of `docker compose exec` and `docker compose run` for this
     * mode. Compose allocates a terminal and keeps the input open unless
     * told otherwise; it accepts `--interactive=false` although its help
     * does not list it.
     *
     * @return list<string>
     */
    public function composeFlags(): array
    {
        return match ($this) {
            self::Attached => [],
            self::Piped => ['-T'],
            self::TtyOnly => ['--interactive=false'],
            self::Detached => ['-d'],
        };
    }

    /**
     * The flags of `docker run` for this mode.
     *
     * @return list<string>
     */
    public function runFlags(): array
    {
        return match ($this) {
            self::Attached => ['-i', '-t'],
            self::Piped => ['-i'],
            self::TtyOnly => ['-t'],
            self::Detached => ['-d'],
        };
    }
}
