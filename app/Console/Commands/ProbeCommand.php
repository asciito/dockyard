<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Models\Project;

/**
 * Started by the supervisor (SiteCheckSchedule) to check whether the sites
 * of the running projects answer, all at once and out of its own process:
 * a site that takes long to answer never holds up the supervisor. It prints
 * the result of each site as JSON, by slug; slugs that are not registered
 * are left out.
 */
class ProbeCommand extends DockyardCommand
{
    protected $signature = 'dockyard:probe
        {slugs* : The projects whose sites to check}';

    protected $description = 'Internal: check whether the sites of projects answer, and print the result as JSON';

    public function handle(Dockyard $dockyard): int
    {
        /** @var list<string> $slugs */
        $slugs = (array) $this->argument('slugs');
        $projects = $dockyard->projects()
            ->filter(fn (Project $project) => in_array($project->slug, $slugs, true))
            ->values()
            ->all();

        $this->json(array_map(
            fn (array $probe) => [...$probe, 'error' => $probe['error']?->toArray()],
            $dockyard->probeMany($projects),
        ));

        return self::SUCCESS;
    }
}
