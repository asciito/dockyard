<?php

namespace App\Console\Commands;

use App\Console\Summary;
use App\Dockyard\Dockyard;

/**
 * Stops a project with `docker compose down` and removes its containers.
 * Its volumes stay.
 */
class DownCommand extends DockyardCommand
{
    protected $signature = 'dockyard:down';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Stop a project and remove its containers';

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Project stopped', function () use ($dockyard) {
            $project = $this->holdProject();
            $project = $this->streaming("Stopping {$project->name}", fn (callable $output) => $dockyard->stop($project->slug, $output));

            return new Summary("{$project->name} stopped");
        });
    }
}
