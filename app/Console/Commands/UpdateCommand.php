<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsPortOption;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;

/**
 * Changes the name a project shows, its web service or that service's port,
 * and publishes it again. The domain stays: that is `rename`.
 */
class UpdateCommand extends DockyardCommand
{
    use ReadsPortOption;

    protected $signature = 'dockyard:update
        {--name= : Name shown for the project; its domain does not change (see `dockyard rename`)}
        {--service= : Compose service that receives web traffic}
        {--port= : Container port of that service}';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Change the name, web service or port of a project and publish it again';

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Project updated', function () use ($dockyard) {
            $attributes = array_filter([
                'name' => $this->option('name'),
                'upstream_service' => $this->option('service'),
                'upstream_port' => $this->portOption(),
            ], fn (mixed $value) => $value !== null);

            if ($attributes === []) {
                throw new DockyardException('Nothing to change: give --name, --service or --port.');
            }

            $project = $this->holdProject();

            $updated = $dockyard->update($project->slug, $attributes);
            $this->components->info("Updated {$updated->name} → ".$dockyard->url($updated));
            $this->components->twoColumnDetail('Upstream', "{$updated->webService?->name}:{$updated->webService?->port}");

            return "{$updated->name} updated";
        });
    }
}
