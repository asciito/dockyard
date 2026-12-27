<?php

namespace App\Desktop\Supervision;

use App\Dockyard\Dockyard;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Log;

/**
 * Once a day, and no sooner than ten minutes after Dockyard opens, so it
 * never competes with what starts then, delete the build cache of the
 * Dockyard machine that nothing has used for a week: left alone, Docker lets
 * it grow to most of the machine's disk. With the user's Docker nothing runs
 * (Dockyard::startCleaningBuildCache()). The supervisor starts it and looks
 * at how it ended in a later tick, so it never holds up the others.
 */
class BuildCacheSchedule
{
    private const FIRST_RUN_MINUTES = 10;

    private const INTERVAL_HOURS = 24;

    /** The number of SIGTERM, which is what the signal() of a process takes. */
    private const TERMINATE = 15;

    private ?CarbonInterface $nextRun = null;

    private ?InvokedProcess $cleaning = null;

    public function __construct(private readonly Dockyard $dockyard) {}

    public function tick(): void
    {
        $this->nextRun ??= now()->addMinutes(self::FIRST_RUN_MINUTES);
        $this->collect();

        if ($this->cleaning !== null
            || now()->lessThan($this->nextRun)
            || $this->dockyard->publishedDockerAvailability() !== true) {
            return;
        }

        $this->nextRun = now()->addHours(self::INTERVAL_HOURS);
        $this->cleaning = rescue(fn () => $this->dockyard->startCleaningBuildCache());
    }

    /**
     * End the cleaning under way, if any: Docker keeps what it had not
     * deleted yet.
     */
    public function stop(): void
    {
        if ($this->cleaning?->running()) {
            rescue(fn () => $this->cleaning->signal(self::TERMINATE), report: false);
        }

        $this->cleaning = null;
    }

    private function collect(): void
    {
        if ($this->cleaning === null || $this->cleaning->running()) {
            return;
        }

        $result = rescue(fn () => $this->cleaning->wait());
        $this->cleaning = null;

        if ($result?->failed()) {
            Log::warning('The build cache of the Dockyard machine could not be cleaned.', ['error' => trim($result->errorOutput())]);
        }
    }
}
