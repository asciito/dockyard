<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\ProgressWriter;
use App\Dockyard\Support\Warnings;
use App\Models\Project;

/**
 * The Vite dev servers of a project, the services labelled `dockyard.vite`,
 * which read its scheme and certificate only when they start.
 */
final class ViteServers
{
    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly Docker $docker,
        private readonly Warnings $warnings,
    ) {}

    /**
     * Recreate the running services labelled `dockyard.vite`, so they pick
     * up the new scheme and certificate: they read it only when they start,
     * and `up -d` leaves a running one alone. A stopped one gets it when it
     * starts. A failure is a warning: HTTPS is already saved, and the next
     * start of the project fixes it.
     */
    public function restart(Project $project, ?callable $output = null): void
    {
        $vite = $this->running($project);

        if ($vite === []) {
            return;
        }

        $services = implode(', ', $vite);
        ProgressWriter::to($output)->line("Restarting the Vite dev server ({$services})…");

        $files = $this->compose->composeFiles($project);
        $result = $this->docker->compose($project->composeProjectName(), $files, ['up', '-d', '--no-deps', '--force-recreate', ...$vite], $project->path, $output);

        if ($result->failed()) {
            $this->warnings->add(DockyardException::commandFailed(
                'The Vite dev server of :name (:services) could not be restarted, so it keeps its previous certificate until the project restarts',
                $result->errorOutput(),
                ['name' => $project->name, 'services' => $services],
            )->reason);
        }
    }

    /**
     * The project's `dockyard.vite` services with a running container,
     * asking Docker again rather than trusting an earlier answer.
     *
     * @return list<string>
     */
    private function running(Project $project): array
    {
        $vite = $this->compose->inspect($project)->viteServices;

        if ($vite === []) {
            return [];
        }

        return array_values(array_intersect($vite, $this->docker->runningServices($project->composeProjectName())));
    }
}
