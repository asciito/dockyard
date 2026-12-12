<?php

namespace App\Console\Commands;

use App\Console\Summary;
use App\Dockyard\Dockyard;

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
        return $this->perform('Project restarted', function () use ($dockyard) {
            $project = $this->holdProject();
            $project = $this->streaming("Restarting {$project->name}", fn (callable $output) => $dockyard->restart($project->slug, $output));

            return new Summary("{$project->name} restarted");
        });
    }
}
