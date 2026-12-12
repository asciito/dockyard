<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\SyncedFolder;

/**
 * Dockyard's API for the registry database itself: whether it can be read,
 * the way out when it cannot, and whether the Dockyard home is on a disk
 * where it is safe. Only Dockyard uses it: it calls Dockyard's collaborators.
 */
trait ManagesRegistry
{
    /**
     * Why the registry database cannot be read, or null when it can.
     */
    public function registryProblem(): ?string
    {
        return $this->database->problem();
    }

    /**
     * Replace an unreadable registry with a copy of the database at $copy.
     * The sites and the add-on composes are left for sync() to rewrite.
     *
     * @return string where the unreadable database was set aside
     *
     * @throws DockyardException when $copy is not a database this Dockyard can use
     */
    public function restoreRegistryFile(string $copy): string
    {
        return $this->recovery->restore($copy);
    }

    /**
     * Set an unreadable registry aside and start with an empty one. The
     * sites of the projects it forgets are left for sync() to remove.
     *
     * @return string where the unreadable database was set aside
     */
    public function startRegistryFileOver(): string
    {
        return $this->recovery->startOver();
    }

    /**
     * Where the Dockyard home is, and whether it is on a network volume or in
     * a folder a sync service keeps in step: there, the registry database in
     * WAL mode is not safe.
     *
     * @return array{path: string, network: bool, synced_by: string|null}
     */
    public function homeStorage(): array
    {
        $home = $this->paths->home();

        return [
            'path' => $home,
            'network' => $this->host->isOnNetworkVolume($home),
            'synced_by' => SyncedFolder::serviceFor($home, HomeDirectory::user()),
        ];
    }

    /**
     * The folder where the app writes its own log (laravel.log): what went
     * wrong when Dockyard failed without expecting it. Outside the Dockyard
     * home, in the app's storage, so the CLI writes there too.
     */
    public function appLogs(): string
    {
        $folder = storage_path('logs');

        Paths::createFolder($folder);

        return $folder;
    }

    /**
     * The Dockyard home's settings folder.
     */
    public function configFolder(): string
    {
        return $this->paths->config();
    }

    /**
     * The registry database file.
     */
    public function registryDatabase(): string
    {
        return $this->paths->database();
    }
}
