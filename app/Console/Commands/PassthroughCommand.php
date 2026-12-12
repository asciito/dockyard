<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\TerminalMode;
use App\Models\Project;
use Throwable;

/**
 * A command that runs a process on the project in the current folder, in
 * the user's terminal, and ends with that process's exit code: `exec`,
 * `artisan` and `compose`. Only when Dockyard cannot start it does the
 * command fail with a message of its own.
 */
abstract class PassthroughCommand extends DockyardCommand
{
    protected function offersToLink(): bool
    {
        return true;
    }

    public function handle(Dockyard $dockyard): int
    {
        try {
            return $this->passthrough($dockyard, $this->projectAtCwd(), $this->terminalMode());
        } catch (Throwable $e) {
            $this->showFailure($e);

            return self::FAILURE;
        }
    }

    /**
     * Run the process and return its exit code.
     */
    abstract protected function passthrough(Dockyard $dockyard, Project $project, TerminalMode $terminal): int;
}
