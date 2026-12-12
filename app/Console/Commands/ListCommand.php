<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\RunState;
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
            $rows = $dockyard->projects()->map(fn (Project $project) => [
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

            $this->table(['Project', 'URL', 'Stack', 'State', 'Path'], $rows->map(fn (array $row) => [
                $row['slug'], $row['url'], $row['stack'], $this->coloredState(RunState::from($row['state'])), $row['path'],
            ])->all());
        });
    }
}
