<?php

namespace App\Console\Commands;

use App\Console\Summary;
use App\Dockyard\Dockyard;

/**
 * Installs the custom Caddy directives of a project (`custom/`) only after
 * a throwaway Caddy accepts them on a copy of the sites; rejected ones are
 * not installed and the running router keeps its configuration.
 */
class ApplyCommand extends DockyardCommand
{
    protected $signature = 'dockyard:apply';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Validate and apply the custom Caddy directives of a project';

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Custom configuration applied', function () use ($dockyard) {
            $project = $this->holdProject();
            $project = $this->streaming("Applying the Caddy configuration of {$project->name}", fn (callable $output) => $dockyard->applyCustomSite($project->slug, $output));

            return new Summary("Custom Caddy configuration applied to {$project->name}");
        });
    }
}
