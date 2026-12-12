<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;

/**
 * Gives a project another name, and with it another slug and domain. It
 * holds the lock of both slugs, the old and the new one, and stops the
 * containers first; they start again at the new domain with `dockyard up`.
 */
class RenameCommand extends DockyardCommand
{
    protected $signature = 'dockyard:rename
        {name : New name; its slug becomes the subdomain}';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Give a project another name, and with it another domain';

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Project renamed', function () use ($dockyard) {
            $project = $this->holdProject();
            $name = (string) $this->argument('name');
            $newSlug = $dockyard->assertCanRename($project->slug, $name);

            // Nothing else may register the new domain meanwhile, the app included.
            if ($newSlug !== $project->slug) {
                $this->hold(OperationKey::project($newSlug), $name);
            }

            $old = $project->domain();
            $hadContainers = $dockyard->status($project)->total > 0;

            $renamed = $dockyard->rename($project->slug, $name);

            if ($renamed->domain() === $old) {
                $this->components->info("Renamed to {$renamed->name}; the domain stays {$old}.");

                return "{$renamed->name} renamed";
            }

            $this->components->info("{$renamed->name} → ".$dockyard->url($renamed));
            $this->components->twoColumnDetail('Old domain', "{$old} (no longer answers)");

            if ($renamed->https) {
                $this->components->twoColumnDetail('HTTPS', 'certificate issued when the project starts');
            }

            if ($hadContainers) {
                $this->components->twoColumnDetail('Containers', 'stopped; run `dockyard up` to start them at the new domain');
            }

            return "{$project->name} is now {$renamed->name}";
        });
    }
}
