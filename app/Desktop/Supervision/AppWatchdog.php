<?php

namespace App\Desktop\Supervision;

use App\Dockyard\Host\Host;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;

/**
 * A crash sends no signal, and the supervisor may be ended along with the
 * app, so guard() starts `dockyard:watchdog` as a detached process: once
 * the app's process exits it calls Supervisor::shutdown(). The app's
 * process is the one serving its API.
 */
class AppWatchdog
{
    /** Most the watchdog's log keeps: each start drops its oldest lines past this size. */
    public const LOG_BYTES = 64 * 1024;

    /** Most lookups of the app's process: the app may not listen yet when the supervisor starts. */
    private const APP_PID_LOOKUPS = 5;

    /** The app's own process, the one serving its API; null while unknown. */
    private ?int $appPid = null;

    private int $appPidLookups = 0;

    /** Whether a watchdog watches the app's process. */
    private bool $guarded = false;

    public function __construct(
        private readonly Operations $operations,
        private readonly Paths $paths,
        private readonly Host $host,
    ) {}

    /**
     * Start the watchdog that stops everything once the app is gone. Only
     * inside the app, and only when its process is known: the watchdog
     * watches nothing else. Calling it again starts no other one, nor does
     * a supervisor started again while a watchdog already watches the app.
     */
    public function guard(): bool
    {
        if ($this->guarded) {
            return true;
        }

        $pid = $this->appPid();

        if ($pid === null) {
            return false;
        }

        if (FileLock::holder($this->paths->watchdogLock()) !== (string) $pid) {
            PrivateFile::keepTail($this->paths->log('watchdog'), self::LOG_BYTES);
            $this->operations->detach(
                $this->paths->log('watchdog'),
                $this->operations->artisan(['dockyard:watchdog', (string) $pid]),
            );
        }

        return $this->guarded = true;
    }

    /**
     * Whether the app is still there: its process lives. That is how an
     * orphaned supervisor notices that the app crashed. The API port is no
     * proof of it: a native dialog left open stops the app from answering
     * while it keeps running. It does not look the process up, guard()
     * does: while it is unknown it cannot tell, and counts the app as
     * running.
     */
    public function appIsRunning(): bool
    {
        return $this->appPid === null || $this->host->isRunning($this->appPid);
    }

    /**
     * The process that serves the app's API: the app itself. Null outside
     * the app, or while it is not found. Looked up while the supervisor
     * starts, a few times at most, since the app may not listen yet; once
     * found it is kept, so a later stall does not hide it.
     */
    private function appPid(): ?int
    {
        if ($this->appPid !== null || $this->appPidLookups >= self::APP_PID_LOOKUPS) {
            return $this->appPid;
        }

        $port = $this->apiPort();

        if ($port === null) {
            $this->appPidLookups = self::APP_PID_LOOKUPS;

            return null;
        }

        $this->appPidLookups++;

        return $this->appPid = $this->host->listenerOf($port);
    }

    /**
     * The port of the app's API; null outside the app.
     */
    private function apiPort(): ?int
    {
        if (! config('nativephp-internal.running')) {
            return null;
        }

        $port = parse_url((string) config('nativephp-internal.api_url'), PHP_URL_PORT);

        return is_int($port) ? $port : null;
    }
}
