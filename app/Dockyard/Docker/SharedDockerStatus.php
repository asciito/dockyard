<?php

namespace App\Dockyard\Docker;

use App\Dockyard\Support\ContainerStatus;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;

/**
 * What Docker is doing, as the app's supervisor last saw it: whether the
 * daemon answers and the containers of each Compose project. The
 * supervisor keeps `state/_docker.json` up to date so the windows can
 * read it instead of asking Docker on every render.
 *
 * The Compose projects that were running the last time Docker answered are
 * kept apart (`state/_last-running.json`): the Dockyard machine starts them
 * again when it comes back from a drop (MachineRecovery). One whose
 * container keeps restarting counts as running: nobody stopped it.
 *
 * The file is current only while its publisher holds `state/_docker.lock`.
 * The system frees the lock when the supervisor ends, however it ends, so
 * a closed or crashed app leaves the file stale and readers ask Docker.
 *
 * @phpstan-import-type Container from Docker
 *
 * @phpstan-type Status array{available: bool, containers: array<array-key, list<Container>>}
 */
final class SharedDockerStatus
{
    public function __construct(private readonly Paths $paths) {}

    /**
     * Become the one process that publishes the status; null while another
     * holds it. The lock is not passed on to the processes the publisher
     * starts: a `docker events` left behind by a killed supervisor would
     * keep the status current.
     */
    public function hold(): ?FileLock
    {
        $this->paths->ensure();

        return FileLock::acquire($this->paths->dockerStatusLock(), inherited: false);
    }

    /**
     * Write the status, unless the file already says the same: every write
     * refreshes the windows. Returns whether it wrote.
     *
     * @param  array<array-key, list<Container>>  $containers
     */
    public function publish(bool $available, array $containers): bool
    {
        $status = ['available' => $available, 'containers' => $available ? $containers : []];

        if (JsonFile::read($this->paths->dockerStatus()) === $status) {
            return false;
        }

        JsonFile::write($this->paths->dockerStatus(), $status);

        if ($available) {
            $this->rememberRunning($containers);
        }

        return true;
    }

    /**
     * The Compose projects with a running container the last time Docker
     * answered: they stay known while it does not answer. PHP turns a
     * numeric key such as `2024` into an integer, hence the casts to string.
     *
     * @return list<string>
     */
    public function lastRunning(): array
    {
        $running = array_filter(JsonFile::read($this->paths->lastRunning()), fn (mixed $project) => is_string($project) || is_int($project));

        return array_values(array_map(strval(...), $running));
    }

    /**
     * The Compose projects with a running container in the published
     * status; none while it is stale or Docker does not answer.
     *
     * @return list<string>
     */
    public function running(): array
    {
        return $this->runningIn($this->current()['containers'] ?? []);
    }

    /**
     * @param  array<array-key, list<Container>>  $containers
     */
    private function rememberRunning(array $containers): void
    {
        $running = $this->runningIn($containers);

        if (JsonFile::read($this->paths->lastRunning()) !== $running) {
            JsonFile::write($this->paths->lastRunning(), $running);
        }
    }

    /**
     * @param  array<array-key, list<Container>>  $containers
     * @return list<string>
     */
    private function runningIn(array $containers): array
    {
        return array_map(strval(...), array_keys(array_filter(
            $containers,
            fn (array $projectContainers) => array_any($projectContainers, fn (array $container) => ! ContainerStatus::isStopped($container)),
        )));
    }

    /**
     * The published status, or null when it is stale: no publisher holds
     * the lock, or none has written yet.
     *
     * @return Status|null
     */
    public function current(): ?array
    {
        if (! FileLock::isHeld($this->paths->dockerStatusLock())) {
            return null;
        }

        $status = JsonFile::read($this->paths->dockerStatus());

        if (! is_bool($status['available'] ?? null) || ! is_array($status['containers'] ?? null)) {
            return null;
        }

        /** @var Status $status */
        return $status;
    }
}
