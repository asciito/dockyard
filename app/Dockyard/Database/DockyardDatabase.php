<?php

namespace App\Dockyard\Database;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use Illuminate\Cache\FileStore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use PDOException;

/**
 * The registry database: projects, their services and add-ons. It lives in
 * the Dockyard home, so the app, the CLI, the operations and the supervisor
 * open the same file, whatever database NativePHP gives the app.
 *
 * Several processes use it at once. The connection, configured in
 * config/database.php, runs in WAL mode, waits for a busy database instead
 * of failing at once, and takes the write lock as soon as a transaction
 * starts, so two writers never both start and then collide.
 */
final class DockyardDatabase
{
    public const CONNECTION = 'dockyard';

    /**
     * How long a process waits for another one to finish migrating.
     */
    private const WAIT_SECONDS = 30;

    /**
     * How long the lock outlives a process that died while migrating.
     */
    private const LOCK_SECONDS = 60;

    public function __construct(
        private readonly Paths $paths,
        private readonly DatabaseManager $databases,
        private readonly ConnectionFactory $factory,
        private readonly Migrator $migrator,
        private readonly Filesystem $files,
        private readonly string $migrations,
    ) {}

    /**
     * Open a connection with $config: to the file in the Dockyard home,
     * unless the configuration names another database (`:memory:` in the
     * tests). The file is created readable by the user only: it holds the
     * add-on credentials in plain text. Laravel only creates a missing
     * SQLite file when `migrate` asks, and not private.
     *
     * @param  array<string, mixed>  $config
     */
    public function connect(array $config, string $name): Connection
    {
        $config['database'] ??= $this->paths->database();

        if ($config['database'] !== ':memory:') {
            PrivateFile::create($config['database']);
        }

        return $this->factory->make($config, $name);
    }

    /**
     * Run the migrations this database lacks. The app calls it when it
     * starts and each `dockyard:*` command before it runs: the CLI may run
     * before the app ever did, or after an update without reopening it.
     * The check costs two small queries; only when something is pending
     * does a process take the lock, so one migrates at a time and the
     * others wait for it.
     *
     * @throws DockyardException when this code is older than the database,
     *                           or another process keeps migrating for too long
     * @throws PDOException when SQLite refuses to update it, as while
     *                      another process keeps it locked
     */
    public function ensureMigrated(): void
    {
        if ($this->isCurrent()) {
            return;
        }

        // An in-memory database belongs to this process alone.
        if ($this->connection()->getDatabaseName() === ':memory:') {
            $this->migrate();

            return;
        }

        try {
            $this->migrationLock()->block(self::WAIT_SECONDS, function (): void {
                // Another process may have migrated while this one waited.
                if (! $this->isCurrent()) {
                    $this->migrate();
                }
            });
        } catch (LockTimeoutException) {
            throw new DockyardException('Another Dockyard process is still updating the database. Try again in a moment.');
        }
    }

    /**
     * Why the registry database cannot be read, or null when it can: it
     * opens and SQLite's own integrity check passes. A file that is not a
     * database opens fine and fails on the first query, so the check
     * queries it. It reads every page, which takes milliseconds for a
     * registry, so the app runs it on each page and the CLI on each command.
     */
    public function problem(): ?string
    {
        try {
            $result = (string) $this->connection()->scalar('PRAGMA quick_check(1)');
        } catch (PDOException $e) {
            return self::reason($e);
        }

        return $result === 'ok' ? null : $result;
    }

    /**
     * The problem() of a database as the user reads it: where it is, what
     * SQLite said and what to do.
     */
    public function unreadable(string $problem): DockyardException
    {
        return new DockyardException('Dockyard cannot read its database [:path]: :problem. Open the Dockyard app to restore a backup or start with an empty one.', ['path' => $this->paths->database(), 'problem' => $problem]);
    }

    /**
     * The names of the migrations this code ships, oldest first.
     *
     * @return list<string>
     */
    public function shippedMigrations(): array
    {
        return array_keys($this->migrator->getMigrationFiles($this->migrations));
    }

    /**
     * SQLite's own words, without the SQL and connection details Laravel
     * adds to a failed query.
     */
    public static function reason(PDOException $e): string
    {
        return (string) ($e->errorInfo[2] ?? $e->getPrevious()?->getMessage() ?? $e->getMessage());
    }

    public function connection(): Connection
    {
        return $this->databases->connection(self::CONNECTION);
    }

    /**
     * A connection of its own to the same database, apart from the one this
     * process reads and writes with. `PRAGMA data_version` only changes when
     * another connection commits, so whoever watches the database for writes
     * needs one: then the writes of this very process count as well.
     */
    public function separateConnection(): Connection
    {
        return $this->connect(config('database.connections.'.self::CONNECTION), self::CONNECTION.'-watcher');
    }

    /**
     * The lock a process holds while it migrates. Laravel's default cache is
     * not shared by the app and the CLI (each sees a different database), so
     * the lock lives in a file cache store of its own in the Dockyard home.
     */
    public function migrationLock(): Lock
    {
        $this->paths->ensure();

        return (new FileStore($this->files, $this->paths->locks()))->lock('registry-migration', self::LOCK_SECONDS);
    }

    /**
     * Whether every migration this code ships has run. A migration that ran
     * but this code does not know means a newer Dockyard migrated it.
     */
    private function isCurrent(): bool
    {
        return $this->migrator->usingConnection(self::CONNECTION, function (): bool {
            $shipped = $this->shippedMigrations();
            $ran = $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : [];

            if (array_diff($ran, $shipped) !== []) {
                throw new DockyardException("This copy of Dockyard is older than its database. Update Dockyard, or reinstall the `dockyard` command from Dockyard's settings.");
            }

            return array_diff($shipped, $ran) === [];
        });
    }

    private function migrate(): void
    {
        $status = Artisan::call('migrate', [
            '--database' => self::CONNECTION,
            '--path' => $this->migrations,
            '--realpath' => true,
            '--force' => true,
        ]);

        if ($status !== 0) {
            throw DockyardException::commandFailed('Could not update the Dockyard database', Artisan::output());
        }
    }
}
