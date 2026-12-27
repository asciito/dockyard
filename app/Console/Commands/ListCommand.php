<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\ContainerStatus;
use App\Models\Project;

/**
 * Lists the registered projects with their address, stack and state, as a
 * table or as JSON. The state is `unknown` while Docker does not answer.
 */
class ListCommand extends DockyardCommand
{
    protected $signature = 'dockyard:list
        {--json : Print JSON}';

    protected $description = 'List registered projects';

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Projects listed', function () use ($dockyard) {
            $projects = $dockyard->projects();
            $rows = $projects->map(fn (Project $project) => [
                'slug' => $project->slug,
                'url' => $dockyard->url($project),
                'stack' => $dockyard->stack($project)->label(),
                'state' => $dockyard->status($project)->state->value,
                'path' => $project->path,
                'start_on_launch' => $project->start_on_launch,
            ])->values();

            if ($this->wantsJson()) {
                $this->json($rows);

                return;
            }

            if ($rows->isEmpty()) {
                $this->components->info('No projects registered yet. Run `dockyard link` inside a project folder.');

                return;
            }

            $this->table(['Project', 'URL', 'Stack', 'State', 'Path'], $projects->map(fn (Project $project) => [
                $project->slug, $dockyard->url($project), $dockyard->stack($project)->label(), $this->state($dockyard->status($project)), $project->path,
            ])->values()->all());
        });
    }

    /**
     * The state, with how many services the user stopped by hand.
     */
    private function state(ContainerStatus $status): string
    {
        $stopped = $status->stoppedByUserCount();

        return $this->coloredState($status->state).($stopped > 0 ? " ({$stopped} stopped by you)" : '');
    }
}
