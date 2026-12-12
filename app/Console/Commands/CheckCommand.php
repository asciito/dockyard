<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\InvalidComposeException;

/**
 * Previews what `link` would do with a folder, without registering it: the
 * stack, the compose file, the web service and the routes. Fails for the same
 * reasons `link` would (see Dockyard::preview() and assertCanLink()).
 */
class CheckCommand extends DockyardCommand
{
    protected $signature = 'dockyard:check
        {path? : Project folder (defaults to the current directory)}
        {--name= : The name it would be registered with (defaults to the folder name)}';

    protected $description = 'Detect the stack and validate the compose file of a folder, without registering it';

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Folder checked', function () use ($dockyard) {
            $path = $this->argument('path') ?: (string) $this->workingFolder();
            $name = $this->option('name');
            $preview = $dockyard->preview($path, $name);
            $stack = $preview->stack;
            $report = $preview->report;

            if ($stack === null || $report === null) {
                throw DockyardException::missingFolder($preview->path);
            }

            $this->components->twoColumnDetail('Name', $preview->slug);
            $this->components->twoColumnDetail('Language', $stack->languageLabel.($stack->runtimeVersion ? " {$stack->runtimeVersion}" : ''));
            $this->components->twoColumnDetail('Framework', ($stack->frameworkLabel ?? '—').($stack->version ? " {$stack->version}" : ''));
            $this->components->twoColumnDetail('Compose file', $report->file ? basename($report->file) : '<fg=red>missing</>');
            $this->components->twoColumnDetail('Upstream', $report->suggestedService ? "{$report->suggestedService}:{$report->suggestedPort}" : '—');

            foreach ($report->routes as $host => $route) {
                $this->components->twoColumnDetail("Route {$host}.{$preview->slug}", "{$route['service']}:{$route['port']}");
            }

            foreach ($report->warnings as $warning) {
                $this->components->warn($warning->english());
            }

            if ($preview->needsCompose) {
                throw DockyardException::noComposeDraft();
            }

            if (! $report->isValid()) {
                throw new InvalidComposeException($report);
            }

            $dockyard->assertCanLink($path, $name);
            $this->components->info('Ready to link.');
        });
    }
}
