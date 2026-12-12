<?php

namespace App\Desktop;

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Support\Paths;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;

/**
 * Tells the supervisor when something the UI shows may have changed, whoever
 * changed it (the app, the `dockyard` CLI, plain `docker`): the registry
 * database (projects, their services and add-ons) and the files under
 * ~/.dockyard (settings, operations, certificates, sites, thumbnails; not
 * the logs). The containers count through the Docker status that
 * DockerStatusPublisher writes under `state/`.
 */
class ChangeWatcher
{
    private ?string $fingerprint = null;

    /**
     * The last read of each text file: its time and size then, the hash of
     * its contents and the second it was read.
     *
     * @var array<string, array{time: int, size: int|false, hash: string|false, at: int}>
     */
    private array $reads = [];

    /** Kept open between calls: its data_version only means something to itself. */
    private ?Connection $registry = null;

    private ?int $registryVersion = null;

    /**
     * The file the connection above has open: recovering the database puts
     * another in its place. False while there is none; null before the
     * first look.
     */
    private int|false|null $registryInode = null;

    public function __construct(
        private readonly Paths $paths,
        private readonly DockyardDatabase $database,
        private readonly DatabaseManager $databases,
    ) {}

    /**
     * Whether anything changed since the previous call. The first call only
     * takes the baseline.
     */
    public function changed(): bool
    {
        $registry = $this->registryChanged();
        $files = $this->filesChanged();

        return $registry || $files;
    }

    public function stop(): void
    {
        $this->registry?->disconnect();
        $this->registry = null;
    }

    /**
     * SQLite raises `PRAGMA data_version` whenever another connection, from
     * any process, commits a write. A database that cannot be read is not a
     * change, unless it took the place of another: the connection is opened
     * again on the next call, with a new baseline, since each connection
     * counts on its own. A missing database is left for the app or the CLI
     * to create.
     */
    private function registryChanged(): bool
    {
        $replaced = $this->registryReplaced();

        if ($this->registryInode === false) {
            return $replaced;
        }

        $version = rescue(function (): int {
            $this->registry ??= $this->database->separateConnection();

            return (int) $this->registry->scalar('PRAGMA data_version');
        }, report: false);

        if ($version === null) {
            $this->registry = null;
            $this->registryVersion = null;

            return $replaced;
        }

        $changed = $this->registryVersion !== null && $version !== $this->registryVersion;
        $this->registryVersion = $version;

        return $replaced || $changed;
    }

    /**
     * Whether another file took the database's place (a restored copy, an
     * empty registry), or one appeared or went away. The connections still
     * read the old file, set aside: this process's own one as well as the
     * watcher's, so both are dropped and open again on the new file.
     */
    private function registryReplaced(): bool
    {
        clearstatcache();

        $inode = @fileinode($this->paths->database());
        $replaced = $this->registryInode !== null && $inode !== $this->registryInode;
        $this->registryInode = $inode;

        if ($replaced) {
            $this->registry?->disconnect();
            $this->registry = null;
            $this->registryVersion = null;
            $this->databases->purge(DockyardDatabase::CONNECTION);
        }

        return $replaced;
    }

    private function filesChanged(): bool
    {
        clearstatcache();

        $files = $this->files();
        $fingerprint = hash('xxh3', implode("\n", array_map($this->describe(...), $files)));
        $changed = $this->fingerprint !== null && $fingerprint !== $this->fingerprint;
        $this->fingerprint = $fingerprint;
        $this->reads = array_intersect_key($this->reads, array_flip($files));

        return $changed;
    }

    /**
     * Text files are compared by contents, so rewriting one unchanged is not a
     * change; thumbnails by size and time.
     */
    private function describe(string $file): string
    {
        $time = @filemtime($file);
        $size = @filesize($file);

        if (str_ends_with($file, '.jpg')) {
            return "{$file}:{$time}:{$size}";
        }

        return $file.':'.$this->contentsHash($file, $time, $size);
    }

    /**
     * Reading every file twice a second costs, so a file keeps the hash of
     * its last read while its time and size stay the same. Times count whole
     * seconds: a file written in the second it was read could change again
     * without moving either, so it is read again until that second is over.
     */
    private function contentsHash(string $file, int|false $time, int|false $size): string|false
    {
        if ($time === false) {
            return false;
        }

        $read = $this->reads[$file] ?? null;

        if ($read !== null && $read['time'] === $time && $read['size'] === $size && $time < $read['at']) {
            return $read['hash'];
        }

        $hash = @hash_file('xxh3', $file);
        $this->reads[$file] = ['time' => $time, 'size' => $size, 'hash' => $hash, 'at' => time()];

        return $hash;
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $patterns = [
            $this->paths->stateFiles(),
            $this->paths->customFiles(),
            $this->paths->generatedComposeFiles(),
            $this->paths->certificateFiles(),
            $this->paths->siteFiles(),
            $this->paths->appliedSiteFiles(),
            $this->paths->thumbnailFiles(),
        ];

        return array_merge(
            [$this->paths->config(), $this->paths->caCertificate()],
            ...array_map(fn (string $pattern) => glob($pattern) ?: [], $patterns),
        );
    }
}
