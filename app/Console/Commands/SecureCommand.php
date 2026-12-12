<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;

/**
 * Enables HTTPS for a project, disables it (--off) or issues a new
 * certificate (--regenerate), and publishes the change to the router.
 */
class SecureCommand extends DockyardCommand
{
    protected $signature = 'dockyard:secure
        {--off : Disable HTTPS}
        {--regenerate : Issue a new certificate}';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Enable, disable or renew HTTPS for a project';

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Certificate updated', function () use ($dockyard) {
            if ($this->option('off') && $this->option('regenerate')) {
                throw new DockyardException('Choose --off or --regenerate, not both.');
            }

            $project = $this->holdProject();
            $slug = $project->slug;

            $project = match (true) {
                (bool) $this->option('off') => $dockyard->unsecure($slug),
                (bool) $this->option('regenerate') => $this->streaming("Regenerating the certificate of {$project->name}", fn (callable $output) => $dockyard->regenerateCertificate($slug, $output)),
                default => $this->streaming("Issuing the certificate of {$project->name}", fn (callable $output) => $dockyard->secure($slug, $output)),
            };

            $this->components->info("{$project->name} → ".$dockyard->url($project));

            return $project->https ? "HTTPS enabled for {$project->name}" : "HTTPS disabled for {$project->name}";
        });
    }
}
