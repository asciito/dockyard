<?php

namespace App\Console\Commands;

use App\Console\Summary;
use App\Dockyard\Dockyard;
use App\Models\Project;

/**
 * Installs the custom Caddy directives of each project given (`custom/`)
 * only after a throwaway Caddy accepts them on a copy of the sites;
 * rejected ones are not installed and the running router keeps its
 * configuration.
 */
class ApplyCommand extends DockyardCommand
{
    protected $signature = 'dockyard:apply';

    protected array $sharedParameters = ['slugs', 'cwd', 'operation'];

    protected $description = 'Validate and apply the custom Caddy directives of one or more projects';

    public function handle(Dockyard $dockyard): int
    {
        return $this->performOnProject(
            'Custom configuration applied',
            'Applying the Caddy configuration of :name',
            fn (Project $project, callable $output) => $dockyard->applyCustomSite($project->slug, $output),
            fn (Project $project) => new Summary("Custom Caddy configuration applied to {$project->name}"),
        );
    }
}
