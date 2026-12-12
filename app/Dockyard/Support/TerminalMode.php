<?php

namespace App\Dockyard\Support;

/**
 * How a command run in a container talks to the user's terminal.
 */
enum TerminalMode
{
    /**
     * The process gets the terminal itself: shells and REPLs work, and
     * Compose keeps its colors and progress.
     */
    case Attached;

    /**
     * Input and output go through pipes (`docker compose exec -T`), for
     * scripts and when the CLI is not run from a terminal.
     */
    case Piped;
}
