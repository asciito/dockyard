<?php

namespace App\Dockyard\Database;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;
use PDOException;

/**
 * The way out of a registry database that cannot be read (see
 * DockyardDatabase::problem()): restore a copy the user chooses, or start
 * with an empty registry. Either way the unreadable database is set aside
 * next to the original, with the time in its name, never deleted: the user
 * may still rescue something from it.
 *
 * Only the app calls this, from its recovery screen, while nothing else can
 * use the database anyway.
 */
final class RegistryRecovery
{
    /** SQLite keeps these next to the database, and applies them to whatever file has its name. */
    private const SIDECARS = ['-wal', '-shm', '-journal'];

    public function __construct(
        private readonly Paths $paths,
        private readonly DockyardDatabase $database,
        private readonly DatabaseManager $databases,
        private readonly Host $host,
    ) {}

    /**
     * Replace the registry with a copy of the database at $copy, once it is
     * known to be a readable Dockyard database this version can use. The
     * file at $copy is not changed: the copy is checked in the home first.
     *
     * @return string where the unreadable database was set aside
     *
     * @throws DockyardException when $copy is not a database this Dockyard can use
     */
    public function restore(string $copy): string
    {
        if (! is_file($copy) || ! is_readable($copy)) {
            throw new DockyardException('[:path] is not a file Dockyard can read.', ['path' => $copy]);
        }

        $staged = $this->paths->database().'.restoring';
        $this->discard($staged);
        PrivateFile::create($staged);

        if (! @copy($copy, $staged)) {
            $this->discard($staged);

            throw new DockyardException('Could not copy [:path] into the Dockyard home.', ['path' => $copy]);
        }

        try {
            $this->assertUsable($staged);
        } catch (DockyardException $e) {
            $this->discard($staged);

            throw $e;
        }

        return $this->replaceWith($staged);
    }

    /**
     * Forget every project and add-on: the registry starts empty.
     *
     * @return string where the unreadable database was set aside
     */
    public function startOver(): string
    {
        return $this->replaceWith(null);
    }

    /**
     * Set the current database aside and move $staged into its place (or
     * leave none, for a new empty one), then open and migrate it.
     */
    private function replaceWith(?string $staged): string
    {
        $this->databases->purge(DockyardDatabase::CONNECTION);

        $database = $this->paths->database();
        $aside = $this->asideName();

        foreach (['', ...self::SIDECARS] as $suffix) {
            if (file_exists($database.$suffix) && ! @rename($database.$suffix, $aside.$suffix)) {
                throw new DockyardException('Could not move [:path] aside.', ['path' => $database.$suffix]);
            }
        }

        if ($staged !== null && ! @rename($staged, $database)) {
            throw new DockyardException('Could not put the copy in place of [:path].', ['path' => $database]);
        }

        $this->database->ensureMigrated();

        return $aside;
    }

    /**
     * The copy has to open, pass SQLite's check, hold Dockyard's tables and
     * have no migration this Dockyard does not know (one from a newer
     * version would refuse to use it right after).
     *
     * @throws DockyardException
     */
    private function assertUsable(string $file): void
    {
        $connection = $this->open($file);

        try {
            $check = (string) $connection->scalar('PRAGMA quick_check(1)');

            if ($check !== 'ok') {
                throw new DockyardException('The copy is damaged: :problem.', ['problem' => $check]);
            }

            $schema = $connection->getSchemaBuilder();

            if (! $schema->hasTable('migrations') || ! $schema->hasTable('projects')) {
                throw new DockyardException('The file is not a Dockyard database.');
            }

            $unknown = array_diff($connection->table('migrations')->pluck('migration')->all(), $this->database->shippedMigrations());

            if ($unknown !== []) {
                throw new DockyardException('The copy comes from a newer Dockyard. Update Dockyard to restore it.');
            }
        } catch (PDOException $e) {
            throw new DockyardException('The file is not a database Dockyard can read: :problem.', ['problem' => DockyardDatabase::reason($e)]);
        } finally {
            $connection->disconnect();
        }
    }

    /**
     * A connection of its own to $file, without WAL: checking the copy
     * must leave no files next to it.
     */
    private function open(string $file): Connection
    {
        return $this->database->connect([
            ...config('database.connections.'.DockyardDatabase::CONNECTION),
            'database' => $file,
            'journal_mode' => null,
        ], DockyardDatabase::CONNECTION.'-restore');
    }

    /**
     * `dockyard.damaged-2026-12-05-153000.sqlite`, in the user's local time:
     * the time they look for. The extension stays, so SQLite tools open it,
     * and its WAL keeps pairing with it.
     */
    private function asideName(): string
    {
        $database = $this->paths->database();
        $stamp = Carbon::now($this->host->timezone())->format('Y-m-d-His');
        $base = dirname($database).'/'.pathinfo($database, PATHINFO_FILENAME).'.damaged-'.$stamp;
        $name = $base.'.sqlite';

        for ($n = 2; file_exists($name); $n++) {
            $name = "{$base}-{$n}.sqlite";
        }

        return $name;
    }

    private function discard(string $file): void
    {
        foreach (['', ...self::SIDECARS] as $suffix) {
            @unlink($file.$suffix);
        }
    }
}
