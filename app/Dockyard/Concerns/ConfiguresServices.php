<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Projects\HostPorts;
use App\Dockyard\Support\ServiceChoice;
use App\Models\Project;

/**
 * Dockyard's API for each service of a project: what the user chooses for it
 * (its role, subdomain, port and Vite server, which win over the compose
 * file) and starting, stopping or restarting it alone. Only Dockyard uses
 * it: it calls Dockyard's collaborators.
 *
 * @phpstan-import-type ServiceRow from ServiceChoice
 * @phpstan-import-type Clash from HostPorts
 * @phpstan-import-type Choice from HostPorts
 */
trait ConfiguresServices
{
    /**
     * Every service of the project as Dockyard routes it, with where its
     * settings come from, then the ones the user configured that the
     * compose file no longer has.
     *
     * @return list<ServiceRow>
     */
    public function services(Project $project): array
    {
        return $this->services->list($project, $this->projectCompose->inspect($project));
    }

    /**
     * Refuse $choice for $service of project $slug before anything is saved
     * or launched, and return it cleaned up.
     *
     * @throws DockyardException when the service, the subdomain or the port is not valid
     */
    public function assertCanConfigureService(string $slug, string $service, ServiceChoice $choice): ServiceChoice
    {
        $project = Project::findBySlugOrFail($slug);

        return $this->services->validate($project, $this->projectCompose->inspect($project), $service, $choice);
    }

    /**
     * Save $choice as the user's for $service and publish the project again:
     * its override and site are rewritten and Caddy reloads.
     *
     * @throws DockyardException when the service, the subdomain or the port is not valid
     */
    #[Slow]
    public function configureService(string $slug, string $service, ServiceChoice $choice): Project
    {
        return $this->linker->configureService($slug, $service, $choice);
    }

    /**
     * The host ports of the project that another registered project or an
     * add-on publishes too, and the ones the user already moved or stopped
     * publishing.
     *
     * @return array{clashes: list<Clash>, choices: list<Choice>}
     */
    public function hostPorts(Project $project): array
    {
        $report = $this->projectCompose->inspect($project);

        return ['clashes' => $this->hostPorts->clashes($project, $report), 'choices' => $this->hostPorts->choices($report)];
    }

    /**
     * Publish host port $port of $service on $to instead, or not at all
     * with null; $to equal to $port undoes the choice. It only writes the
     * registry, so it is not slow: the override changes the next time the
     * project starts.
     *
     * @throws DockyardException when the override cannot apply the choice (see ProjectServices::choosePort())
     */
    public function choosePublishedPort(string $slug, string $service, int $port, ?int $to): Project
    {
        return $this->choosePublishedPorts($slug, $service, [[$port, $to]]);
    }

    /**
     * choosePublishedPort() for several ports of $service, in order: when
     * one is refused, none is saved.
     *
     * @param  list<array{0: int, 1: ?int}>  $choices  [port, new port or null]
     *
     * @throws DockyardException as choosePublishedPort()
     */
    public function choosePublishedPorts(string $slug, string $service, array $choices): Project
    {
        $project = Project::findBySlugOrFail($slug);

        $project->getConnection()->transaction(function () use ($project, $service, $choices): void {
            foreach ($choices as [$port, $to]) {
                $this->services->choosePort($project, $this->projectCompose->inspect($project), $service, $port, $to);
            }
        });

        return $project;
    }

    /**
     * Forget what the user chose for $service, so the compose file decides
     * again, and publish the project.
     */
    #[Slow]
    public function resetService(string $slug, string $service): Project
    {
        return $this->linker->resetService($slug, $service);
    }

    /**
     * Start $service of the project and the services it depends on, with the
     * same checks and preparation as start().
     *
     * @throws DockyardException when the project has no such service or it cannot start
     */
    #[Slow]
    public function startService(string $slug, string $service, ?callable $output = null): Project
    {
        return $this->runner->startService($slug, $service, $output);
    }

    /**
     * Stop $service of the project and nothing else, and remember that the
     * user did: the project keeps showing as running without it.
     *
     * @throws DockyardException when the service has no container or cannot be stopped
     */
    #[Slow]
    public function stopService(string $slug, string $service, ?callable $output = null): Project
    {
        return $this->runner->stopService($slug, $service, $output);
    }

    /**
     * Like startService(), but the container of $service is created again
     * even while it runs, so changes to the compose files take effect.
     *
     * @throws DockyardException when the project has no such service or it cannot start
     */
    #[Slow]
    public function restartService(string $slug, string $service, ?callable $output = null): Project
    {
        return $this->runner->restartService($slug, $service, $output);
    }
}
