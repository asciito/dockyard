<?php

namespace App\Dockyard\Host;

use Illuminate\Support\Sleep;
use InvalidArgumentException;

/**
 * The processes of this Mac, through signals: whether one still runs, and
 * ending one with the process group it leads. Every signal Dockyard sends
 * goes through sendSignal().
 */
class ProcessSignals
{
    /** EPERM: the process exists but belongs to another user. */
    private const NOT_PERMITTED = 1;

    /** The signals terminate() sends: first a request to end, then the order. */
    private const SIGTERM = 15;

    private const SIGKILL = 9;

    /** Signal 0: delivers nothing, only checks that the target exists. */
    private const NO_SIGNAL = 0;

    /** How long terminate() waits between checks that the process ended. */
    private const TERMINATE_POLL_MILLISECONDS = 100;

    /**
     * Whether the process $pid still exists. A process that is busy (an app
     * showing a native dialog) still counts. 0 and 1 (Dockyard's own group
     * and launchd) always do, so they are not asked.
     */
    public function isRunning(int $pid): bool
    {
        return abs($pid) <= 1 || $this->signalTargetExists($pid);
    }

    /**
     * End the process $pid and the process group it leads: a background
     * operation and what it started, such as `docker compose`. It is asked to
     * end first (SIGTERM) and made to after $graceSeconds (SIGKILL). The
     * group is waited on as a whole: when its leader ends but another member
     * ignores the request, that member is killed too. A $pid that leads no
     * group is ended alone. The caller makes sure $pid is the process it
     * means: a PID alone may have been reused.
     *
     * @throws InvalidArgumentException for 0, 1 and negative PIDs: the kernel, launchd and process groups
     */
    public function terminate(int $pid, int $graceSeconds = 5): void
    {
        if ($pid <= 1) {
            throw new InvalidArgumentException("[{$pid}] is not a process Dockyard can end.");
        }

        $target = $this->sendSignal(-$pid, self::SIGTERM) === 0 ? -$pid : $pid;

        if ($target === $pid) {
            $this->sendSignal($pid, self::SIGTERM);
        }

        $deadline = now()->addSeconds($graceSeconds);

        while ($this->signalTargetExists($target)) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                $this->sendSignal($target, self::SIGKILL);

                return;
            }

            Sleep::for(self::TERMINATE_POLL_MILLISECONDS)->milliseconds();
        }
    }

    /**
     * Send $signal to the process $target, or to the process group -$target
     * for a negative one; signal 0 sends nothing and only checks it exists.
     * Returns 0 when it was sent, otherwise the error (ESRCH: nobody there,
     * EPERM: it belongs to another user).
     *
     * @throws InvalidArgumentException for 0, 1 and -1: Dockyard's own group, launchd and every process
     */
    public function sendSignal(int $target, int $signal): int
    {
        if (abs($target) <= 1) {
            throw new InvalidArgumentException("[{$target}] is not a process Dockyard can signal.");
        }

        return posix_kill($target, $signal) ? 0 : posix_get_last_error();
    }

    /**
     * Whether the process $target, or the process group -$target for a
     * negative one, still has a process in it, even one that belongs to
     * another user.
     */
    private function signalTargetExists(int $target): bool
    {
        $error = $this->sendSignal($target, self::NO_SIGNAL);

        return $error === 0 || $error === self::NOT_PERMITTED;
    }
}
