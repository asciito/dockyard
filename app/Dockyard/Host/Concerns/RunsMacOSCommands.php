<?php

namespace App\Dockyard\Host\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/**
 * Runs a macOS command with a time limit: one that runs past it is reported
 * as the command failing, never as a timeout that escapes.
 */
trait RunsMacOSCommands
{
    /**
     * Run $command for at most $timeout seconds. One that runs past it is
     * reported as the command failing, with how long it had.
     *
     * @param  list<string>  $command
     * @param  array<string, string>  $environment
     * @param  string|null  $shown  how the timeout names the command, when not by its arguments
     *
     * @throws DockyardException when it does not finish in time
     */
    private function run(array $command, int $timeout, array $environment = [], ?string $shown = null): ProcessResult
    {
        try {
            return Process::env($environment)->timeout($timeout)->run($command);
        } catch (ProcessTimedOutException) {
            throw DockyardException::timedOut($shown ?? implode(' ', $command), $timeout, 'macOS');
        }
    }

    /**
     * Whether $command finished without an error within $timeout seconds.
     *
     * @param  list<string>  $command
     * @param  array<string, string>  $environment
     */
    private function succeeds(array $command, int $timeout, array $environment = []): bool
    {
        try {
            return $this->run($command, $timeout, $environment)->successful();
        } catch (DockyardException) {
            return false;
        }
    }
}
