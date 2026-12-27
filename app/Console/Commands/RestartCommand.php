<?php

namespace App\Console\Commands;

use App\Console\Summary;
use App\Dockyard\Dockyard;
use App\Models\Project;

/**
 * Stops a project and starts it again, under one lock.
 */
class RestartCommand extends DockyardCommand
{
    protected $signature = 'dockyard:restart';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Restart a project';

    protected function offersToLink(): bool
    {
        return true;
    }

    public function handle(Dockyard $dockyard): int
    {
        return $this->performOnProject(
            'Project restarted',
            'Restarting :name',
            fn (Project $project, callable $output) => $dockyard->restart($project->slug, $output),
            fn (Project $project) => new Summary("{$project->name} restarted"),
        );
    }
}
