<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Operations\Slow;
use App\Models\Project;

/**
 * Dockyard's API for the router stack (Caddy and its helpers). Only Dockyard
 * uses it: it calls Dockyard's collaborators.
 */
trait ManagesRouter
{
    #[Slow]
    public function startRouter(?callable $output = null): void
    {
        $this->router->up($output);
    }

    #[Slow]
    public function stopRouter(?callable $output = null): void
    {
        $this->router->down($output);
    }

    #[Slow]
    public function reloadRouter(): void
    {
        $this->router->reload();
    }

    /**
     * State of each container of the router, from the containers Docker
     * listed last in this request (in the windows, as the supervisor last
     * saw them).
     *
     * @return array<string, string> container role => state (running, exited, missing)
     */
    public function routerStatus(): array
    {
        return $this->router->status();
    }

    /**
     * Whether Caddy is running, from the containers Docker listed last in
     * this request.
     */
    public function isRouterRunning(): bool
    {
        return $this->router->isRunning();
    }

    /**
     * Like isRouterRunning(), but asks Docker again.
     */
    public function isRouterRunningNow(): bool
    {
        return $this->router->isRunningNow();
    }

    /**
     * The last $lines lines Caddy wrote to its log: requests it could not
     * route, certificates it could not load, configuration it refused.
     */
    public function routerLogs(int $lines = 300): string
    {
        return $this->router->logs($lines);
    }

    /**
     * The name of the Docker network the router, the projects and the
     * add-ons share.
     */
    public function sharedNetwork(): string
    {
        return $this->router->network();
    }

    /**
     * The Caddy site Dockyard wrote for the project, if any.
     */
    public function siteConfig(Project $project): ?string
    {
        return $this->caddy->read($project->slug);
    }
}
