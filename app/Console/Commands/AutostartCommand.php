<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;

/**
 * Marks a project, or an add-on with --addon, to start when Dockyard opens;
 * --off unmarks it. It only writes the registry: nothing starts now.
 */
class AutostartCommand extends DockyardCommand
{
    protected $signature = 'dockyard:autostart
        {--addon= : Mark this add-on instead}
        {--off : Do not start it when Dockyard opens}';

    protected array $sharedParameters = ['slug', 'cwd'];

    protected $description = 'Start a project or an add-on when Dockyard opens';

    public function handle(Dockyard $dockyard): int
    {
        $enabled = ! $this->option('off');

        return $this->perform($enabled ? 'Marked to start on launch' : 'Unmarked to start on launch', function () use ($dockyard, $enabled) {
            $addonName = $this->option('addon');

            if ($addonName === null) {
                $name = $dockyard->startOnLaunch($this->project()->slug, $enabled)->name;
            } else {
                $name = $dockyard->startAddonOnLaunch($this->findAddon($addonName)->key, $enabled)->name;
            }

            $this->components->info($enabled
                ? "{$name} starts when Dockyard opens."
                : "{$name} no longer starts when Dockyard opens.");
        });
    }
}
