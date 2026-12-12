<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Docker\LeftoverVolumes;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Support\FileLock;
use Illuminate\Contracts\Process\InvokedProcess;

/**
 * Dockyard's API for Docker itself: whether it answers and what it does.
 * Only Dockyard uses it: it calls Dockyard's collaborators.
 *
 * @phpstan-import-type LeftoverVolume from LeftoverVolumes
 */
trait QueriesDocker
{
    /**
     * The volumes of add-ons and generated projects that are gone.
     *
     * @return list<LeftoverVolume>
     *
     * @throws DockyardException when Docker does not answer
     */
    public function leftoverVolumes(): array
    {
        return $this->leftoverVolumes->find();
    }

    /**
     * Delete leftover volumes, with their data.
     *
     * @param  list<string>  $names
     *
     * @throws DockyardException when a name is not a leftover volume, or one could not be deleted
     */
    #[Slow]
    public function removeLeftoverVolumes(array $names, ?callable $output = null): void
    {
        $this->leftoverVolumes->remove($names, $output);
    }

    /**
     * Whether the Docker daemon answers. In the windows, as the supervisor
     * last saw it while it publishes; see Docker.
     */
    public function isDockerAvailable(): bool
    {
        return $this->docker->available();
    }

    /**
     * Whether Docker answered in the status the supervisor last published,
     * or null while none is current. Never asks Docker.
     */
    public function publishedDockerAvailability(): ?bool
    {
        return $this->dockerStatus->current()['available'] ?? null;
    }

    /**
     * The Compose projects with a running container in the status the
     * supervisor last published; none while it is not current or Docker
     * does not answer. Never asks Docker.
     *
     * @return list<string>
     */
    public function publishedRunningComposeProjects(): array
    {
        return $this->dockerStatus->running();
    }

    /**
     * Stream container lifecycle events, one line each, until the process is
     * signalled. It exits on its own when the Docker daemon goes away.
     */
    public function containerEvents(): InvokedProcess
    {
        return $this->docker->events();
    }

    /**
     * Start listing the containers without waiting for Docker. Pass its
     * output to publishDockerStatus() once it ends.
     *
     * @throws DockyardException when there is no docker CLI
     */
    public function startListingContainers(): InvokedProcess
    {
        return $this->docker->startListingContainers();
    }

    /**
     * Become the one process that publishes what Docker runs (the
     * supervisor); null while another one does.
     */
    public function holdDockerStatus(): ?FileLock
    {
        return $this->dockerStatus->hold();
    }

    /**
     * Publish what Docker runs for the windows to read: the output of a
     * listing, or null when Docker did not answer. Nothing is written when
     * it did not change. Returns whether it wrote.
     */
    public function publishDockerStatus(?string $listing): bool
    {
        return $listing === null
            ? $this->dockerStatus->publish(false, [])
            : $this->dockerStatus->publish(true, $this->docker->containersFromListing($listing));
    }
}
