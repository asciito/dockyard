<?php

namespace App\Console\Commands;

use App\Console\Summary;
use App\Dockyard\Dockyard;
use App\Models\Project;

/**
 * Stops each project given with `docker compose down` and removes its
 * containers. Its volumes stay.
 */
class DownCommand extends DockyardCommand
{
    protected $signature = 'dockyard:down';

    protected array $sharedParameters = ['slugs', 'cwd', 'operation'];

    protected $description = 'Stop one or more projects and remove their containers';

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
