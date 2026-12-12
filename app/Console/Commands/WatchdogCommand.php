<?php

namespace App\Console\Commands;

use App\Desktop\Supervisor;
use App\Dockyard\Host\Host;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Sleep;

/**
 * Started by the supervisor as a detached process: waits for the app's
 * process to exit and then stops everything (see Supervisor::shutdown()).
 * It covers the quits that send no signal the supervisor can act on, such
 * as a crash. It watches the process, not the app's API port: a native
 * dialog left open stops the app from answering while it keeps running.
 *
 * One watchdog per app: it holds the watchdog lock with the app's process in
 * it, and leaves when another one already watches that process.
 */
class WatchdogCommand extends DockyardCommand
{
    protected $signature = 'dockyard:watchdog
        {pid : The app\'s process}
        {--tick=1000 : Milliseconds between checks}';

    protected $description = 'Internal: tear everything down once the app\'s process exits';

    protected function needsRegistry(): bool
    {
        return false;
    }

    public function handle(Host $host, Supervisor $supervisor, Paths $paths): int
    {
        $pid = (int) $this->argument('pid');

        if ($pid <= 1) {
            $this->components->error("[{$this->argument('pid')}] is not the app's process.");

            return self::FAILURE;
        }

        $tick = max(100, (int) $this->option('tick'));
        $lockPath = $paths->watchdogLock();
        $lock = $this->watch($lockPath, $pid);

        if ($lock === null && FileLock::holder($lockPath) === (string) $pid) {
            $this->line("Another watchdog already watches the app (pid {$pid}).");

            return self::SUCCESS;
        }

        $this->line('['.now()->toDateTimeString()."] Watching the app (pid {$pid}).");

        while ($host->isRunning($pid)) {
            Sleep::usleep($tick * 1000);
            $lock ??= $this->watch($lockPath, $pid);
        }

        $this->line('['.now()->toDateTimeString().'] '.$supervisor->shutdown());

        return self::SUCCESS;
    }

    /**
     * Take the watchdog lock at $path for the app's process $pid; null while
     * another watchdog holds it. The teardown this one starts does not
     * inherit it.
     */
    private function watch(string $path, int $pid): ?FileLock
    {
        $lock = FileLock::acquire($path, inherited: false);
        $lock?->write((string) $pid);

        return $lock;
    }
}
