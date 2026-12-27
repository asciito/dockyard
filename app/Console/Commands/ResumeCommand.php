<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Models\Project;

/**
 * Internal: how the app starts a project no one asked for just now, when it
 * opens or its machine started again. Unlike UpCommand, it leaves the
 * services the user stopped by hand stopped.
 */
class ResumeCommand extends DockyardCommand
{
    protected $signature = 'dockyard:resume';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Internal: start a project, leaving the services the user stopped by hand stopped';

    public function handle(Dockyard $dockyard): int
    {
        return $this->performOnProject(
            'Project started',
            'Starting :name',
            fn (Project $project, callable $output) => $dockyard->resume($project->slug, $output),
            fn (Project $project) => "{$project->name} is running",
        );
    }
}
