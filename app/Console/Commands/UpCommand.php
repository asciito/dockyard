<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;

/**
 * Starts a project with `docker compose up -d`, and the router first when it
 * is not running.
 */
class UpCommand extends DockyardCommand
{
    protected $signature = 'dockyard:up';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Start a project (and the router if needed)';

    protected function offersToLink(): bool
    {
        return true;
    }

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Project started', function () use ($dockyard) {
            $project = $this->holdProject();
            $project = $this->streaming("Starting {$project->name}", fn (callable $output) => $dockyard->start($project->slug, $output));
            $this->components->info("{$project->name} is up at ".$dockyard->url($project));

            return "{$project->name} is running";
        });
    }
}
