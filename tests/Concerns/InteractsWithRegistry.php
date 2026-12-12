<?php

namespace Tests\Concerns;

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Dockyard;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * The registry database and the configuration file in the Dockyard home.
 */
trait InteractsWithRegistry
{
    /**
     * Move the registry database from memory to its file in the Dockyard
     * home, migrated: as the app and the CLI use it.
     */
    protected function registryDatabaseOnDisk(): void
    {
        config(['database.connections.dockyard.database' => null]);
        DB::purge(DockyardDatabase::CONNECTION);

        app(DockyardDatabase::class)->ensureMigrated();
    }

    /**
     * A copy of the registry as `sqlite3 .backup` makes it, outside the
     * Dockyard home. Returns its path.
     */
    protected function registryBackup(): string
    {
        $copy = dirname($this->home).'/backup-'.bin2hex(random_bytes(3)).'.sqlite';
        DB::connection(DockyardDatabase::CONNECTION)->statement('VACUUM INTO ?', [$copy]);

        return $copy;
    }

    /**
     * Put a file that is not a database where the registry database goes.
     */
    protected function unreadableRegistryDatabase(): void
    {
        config(['database.connections.dockyard.database' => null]);
        DB::purge(DockyardDatabase::CONNECTION);

        File::ensureDirectoryExists($this->home);
        file_put_contents($this->home.'/dockyard.sqlite', str_repeat('not a database ', 100));
    }

    /**
     * Leave the registry database as a newer Dockyard would: with a migration
     * this code does not ship.
     */
    protected function registryDatabaseFromNewerVersion(): void
    {
        $migrator = app('migrator');

        $migrator->usingConnection(DockyardDatabase::CONNECTION, function () use ($migrator): void {
            if (! $migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }

            $migrator->getRepository()->log('2099_01_01_000000_from_a_newer_dockyard', 1);
        });
    }

    /**
     * Run as a fresh installation, where the setup assistant was never completed.
     */
    protected function freshInstallation(): void
    {
        $paths = app(Paths::class);
        $paths->ensure();

        JsonFile::write($paths->config(), [...JsonFile::read($paths->config()), 'onboarding_completed_at' => null]);
    }
}
