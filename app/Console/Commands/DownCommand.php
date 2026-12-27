<?php

namespace App\Console\Commands;

use App\Console\Summary;
use App\Dockyard\Dockyard;
use App\Models\Project;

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
        return $this->performOnProject(
            'Project stopped',
            'Stopping :name',
            fn (Project $project, callable $output) => $dockyard->stop($project->slug, $output),
            fn (Project $project) => new Summary("{$project->name} stopped"),
        );
    }
}
