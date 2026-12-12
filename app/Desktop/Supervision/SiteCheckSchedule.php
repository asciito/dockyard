<?php

namespace App\Desktop\Supervision;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\Operations;
use App\Models\Project;
use Illuminate\Contracts\Process\InvokedProcess;

/**
 * Checks whether the sites of the running projects answer and publishes the
 * result for the windows (`state/_sites.json`), so that no window ever
 * requests a site: the app serves one request at a time, and a site that
 * takes long to answer would hold up every click.
 *
 * The check runs in a child process, `dockyard:probe`, that requests every
 * due site at once. The supervisor starts it and collects it in later
 * ticks, as it does with the Docker listing (DockerStatusPublisher), so a
 * site that hangs never stalls the tick. One batch runs at a time; one that
 * runs past BATCH_TIMEOUT_SECONDS is ended, and its sites count as not
 * checked.
 *
 * A site is due as soon as its project runs, then every 30 seconds while it
 * answers and every 5 while it does not, back to every 30 after two minutes
 * without answering (SiteChecks). Whether a project runs comes from the
 * published Docker status: the result of a project that stopped, or of
 * every project while Docker does not answer, is deleted. Only the
 * supervisor that publishes the Docker status checks the sites.
 */
class SiteCheckSchedule
{
    /** Seconds between looks for the sites that are due. */
    private const PLAN_SECONDS = 1;

    private const BATCH_TIMEOUT_SECONDS = 10;

    /** The number of SIGTERM, which is what the signal() of a process takes. */
    private const TERMINATE = 15;

    private ?InvokedProcess $batch = null;

    /**
     * The sites the batch under way checks: a project that stops meanwhile
     * leaves it, so its result is not published.
     *
     * @var list<string>
     */
    private array $batchSlugs = [];

    private int $batchDeadline = 0;

    /**
     * When the last check of each site ended, by slug.
     *
     * @var array<string, int>
     */
    private array $checkedAt = [];

    private int $planAt = 0;

    public function __construct(
        private readonly Dockyard $dockyard,
        private readonly Operations $operations,
    ) {}

    /**
     * $publishing says whether this supervisor publishes the Docker status
     * (DockerStatusPublisher::publishing()).
     */
    public function tick(bool $publishing): void
    {
        if (! $publishing) {
            return;
        }

        $this->collect();

        $now = now()->getTimestamp();

        if ($now < $this->planAt) {
            return;
        }

        $this->planAt = $now + self::PLAN_SECONDS;

        rescue(fn () => $this->startDueChecks());
    }

    /**
     * End the batch under way, if any.
     */
    public function stop(): void
    {
        if ($this->batch?->running()) {
            rescue(fn () => $this->batch->signal(self::TERMINATE), report: false);
        }

        $this->batch = null;
        $this->batchSlugs = [];
    }

    private function collect(): void
    {
        if ($this->batch === null) {
            return;
        }

        if ($this->batch->running()) {
            if (now()->getTimestamp() >= $this->batchDeadline) {
                rescue(fn () => $this->batch->signal(self::TERMINATE), report: false);
                $this->finish(null);
            }

            return;
        }

        $result = rescue(fn () => $this->batch->wait());

        $this->finish($result?->successful() ? $result->output() : null);
    }

    /**
     * Publish what the batch found, or that its sites could not be checked
     * when $output is null.
     */
    private function finish(?string $output): void
    {
        $slugs = $this->batchSlugs;
        $this->batch = null;
        $this->batchSlugs = [];

        foreach ($slugs as $slug) {
            $this->checkedAt[$slug] = now()->getTimestamp();
        }

        if ($slugs === []) {
            return;
        }

        rescue(fn () => $output === null
            ? $this->dockyard->failSiteChecks($slugs)
            : $this->dockyard->publishSiteChecks($slugs, $output));
    }

    /**
     * Forget the sites of the projects that no longer run, then, unless a
     * batch is under way, start one with the sites that are due.
     */
    private function startDueChecks(): void
    {
        $running = $this->dockyard->publishedRunningComposeProjects();
        $projects = $this->dockyard->projects()
            ->filter(fn (Project $project) => in_array($project->composeProjectName(), $running, true));
        $slugs = $projects->map(fn (Project $project) => $project->slug)->values()->all();

        $this->dockyard->keepOnlySiteChecks($slugs);
        $this->checkedAt = array_intersect_key($this->checkedAt, array_flip($slugs));
        $this->batchSlugs = array_values(array_intersect($this->batchSlugs, $slugs));

        if ($this->batch !== null) {
            return;
        }

        $now = now()->getTimestamp();
        $due = $projects
            ->filter(fn (Project $project) => ! isset($this->checkedAt[$project->slug])
                || $now >= $this->checkedAt[$project->slug] + $this->dockyard->siteCheckInterval($this->dockyard->siteCheck($project)))
            ->map(fn (Project $project) => $project->slug)
            ->values()
            ->all();

        if ($due === []) {
            return;
        }

        $this->batchSlugs = $due;
        $this->batchDeadline = $now + self::BATCH_TIMEOUT_SECONDS;
        $this->batch = rescue(fn () => $this->operations->startArtisan(['dockyard:probe', '--', ...$due]));

        if ($this->batch === null) {
            $this->finish(null);
        }
    }
}
