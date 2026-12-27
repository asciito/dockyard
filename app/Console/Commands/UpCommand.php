<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Models\Project;

/**
 * Starts each project given with `docker compose up -d`, and the router
 * first when it is not running.
 */
class UpCommand extends DockyardCommand
{
    protected $signature = 'dockyard:up';

    protected array $sharedParameters = ['slugs', 'cwd', 'operation'];

    protected $description = 'Start one or more projects (and the router if needed)';

    protected function offersToLink(): bool
    {
        return true;
    }

    public function handle(Dockyard $dockyard): int
    {
        return $this->performOnProject(
            'Project started',
            'Starting :name',
            fn (Project $project, callable $output) => $dockyard->start($project->slug, $output),
            function (Project $project) use ($dockyard) {
                $this->components->info("{$project->name} is up at ".$dockyard->url($project));

                return "{$project->name} is running";
            },
        );
    }
}
