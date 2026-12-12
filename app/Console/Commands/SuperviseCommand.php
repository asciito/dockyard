<?php

namespace App\Console\Commands;

use App\Desktop\Supervisor;
use Illuminate\Support\Sleep;

/**
 * Long-lived child process started by the desktop app. Every tick it runs the
 * jobs of Supervisor: publish what Docker runs, start the Dockyard machine
 * again when it drops, check the sites of the running projects, tell the
 * windows when something changed, refresh stale thumbnails and carry out a
 * quit requested from the menu bar. A tick that fails
 * is reported and the next one runs. It stops once the app is gone; the
 * teardown after ⌘Q or a crash is started by the watchdog it spawns
 * (dockyard:watchdog).
 */
class SuperviseCommand extends DockyardCommand
{
    protected $signature = 'dockyard:supervise
        {--tick=500 : Milliseconds between checks}';

    protected $description = 'Internal: keep the windows in sync while the app is open and tear everything down when it quits';

    /** How often (milliseconds) to check that the app is still there. */
    private const APP_CHECK_MS = 2000;

    private bool $stopRequested = false;

    protected function needsRegistry(): bool
    {
        return false;
    }

    public function handle(Supervisor $supervisor): int
    {
        pcntl_async_signals(true);

        foreach ([SIGTERM, SIGINT, SIGHUP] as $signal) {
            pcntl_signal($signal, fn () => $this->stopRequested = true);
        }

        $this->line('['.now()->toDateTimeString().'] Dockyard supervisor running (pid '.getmypid().').');

        $guarded = $supervisor->guard();

        if (! $guarded) {
            $this->line('Not running inside the app, or its process is not known yet: nothing is stopped when it quits.');
        }

        $tick = max(100, (int) $this->option('tick'));
        $checkEvery = max(1, intdiv(self::APP_CHECK_MS, $tick));
        $ticks = 0;

        try {
            while (! $this->stopping()) {
                Sleep::usleep($tick * 1000);

                if ($this->stopping()) {
                    break;
                }

                if (++$ticks % $checkEvery === 0) {
                    if (! $guarded) {
                        $guarded = $supervisor->guard();

                        if ($guarded) {
                            $this->line('Found the app\'s process: the watchdog stops everything when it quits.');
                        }
                    }

                    if (! $supervisor->appIsRunning()) {
                        $this->line('The app is gone.');

                        break;
                    }
                }

                rescue(fn () => $supervisor->tick());
            }
        } finally {
            $supervisor->stop();
            $this->line('['.now()->toDateTimeString().'] Supervisor stopped.');
        }

        return self::SUCCESS;
    }

    /**
     * Whether a signal asked the supervisor to stop. Read through a method:
     * the signal handler changes it between two reads.
     *
     * @phpstan-impure
     */
    private function stopping(): bool
    {
        return $this->stopRequested;
    }
}
