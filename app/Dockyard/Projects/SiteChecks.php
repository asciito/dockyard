<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;

/**
 * Whether the sites of the running projects answer, as the supervisor last
 * checked them (`state/_sites.json`), so the windows can show it without
 * requesting the sites themselves.
 *
 * An entry says since when its result holds, not when the site was last
 * checked: the file is written only when a result changes (whether the app
 * answered, the status, whether the site could be checked at all), because
 * every write refreshes the windows. The text of an error does not count: it
 * changes on every attempt.
 *
 * Like `_docker.json` (SharedDockerStatus), the file is current only while
 * the supervisor holds `state/_docker.lock`.
 *
 * @phpstan-type Probe array{reachable: bool, status: int|null, error: Message|null}
 * @phpstan-type SiteCheck array{reachable: bool, status: int|null, error: Message|null, failed: bool, since: int}
 */
final class SiteChecks
{
    /** Seconds between checks of a site that answers. */
    public const int REACHABLE_SECONDS = 30;

    /** Seconds between checks of a site that does not answer, or could not be checked. */
    public const int UNREACHABLE_SECONDS = 5;

    /**
     * Seconds in a row without answering after which a site is checked only
     * every REACHABLE_SECONDS: a site that is down for good would otherwise
     * start a PHP process every few seconds for as long as the app is open.
     */
    public const int SLOW_DOWN_AFTER_SECONDS = 120;

    public function __construct(private readonly Paths $paths) {}

    /**
     * Record what the checks of the sites in $probes found, and that the
     * sites in $failed could not be checked. Returns whether it wrote.
     *
     * @param  array<array-key, Probe>  $probes  slug => what its check found
     * @param  list<string>  $failed
     */
    public function record(array $probes, array $failed = []): bool
    {
        $stored = $this->stored();
        $entries = $stored;

        foreach ($probes as $slug => $probe) {
            $entries[$slug] = $this->entry($entries[$slug] ?? null, $probe['reachable'], $probe['status'], $probe['error'], false);
        }

        foreach ($failed as $slug) {
            $entries[$slug] = $this->entry($entries[$slug] ?? null, false, null, null, true);
        }

        return $this->write($entries, $stored);
    }

    /**
     * Record that the sites of $slugs could not be checked: the check did
     * not end in time, or failed. Returns whether it wrote.
     *
     * @param  list<string>  $slugs
     */
    public function recordFailed(array $slugs): bool
    {
        return $this->record([], $slugs);
    }

    /**
     * Record what `dockyard:probe` printed for the sites of $slugs. A site it
     * printed nothing usable for counts as not checked. Returns whether it
     * wrote.
     *
     * @param  list<string>  $slugs
     */
    public function recordOutput(array $slugs, string $output): bool
    {
        $printed = json_decode($output, true);
        $probes = [];
        $failed = [];

        foreach ($slugs as $slug) {
            $probe = is_array($printed) ? self::probeFrom($printed[$slug] ?? null) : null;

            if ($probe === null) {
                $failed[] = $slug;
            } else {
                $probes[$slug] = $probe;
            }
        }

        return $this->record($probes, $failed);
    }

    /**
     * Forget the results of every site but those of $slugs. Returns whether
     * it wrote.
     *
     * @param  list<string>  $slugs
     */
    public function keepOnly(array $slugs): bool
    {
        $stored = $this->stored();

        return $this->write(array_intersect_key($stored, array_flip($slugs)), $stored);
    }

    /**
     * The results by slug, or null when they are stale: no supervisor holds
     * the lock.
     *
     * @return array<string, SiteCheck>|null
     */
    public function current(): ?array
    {
        if (! FileLock::isHeld($this->paths->dockerStatusLock())) {
            return null;
        }

        $checks = [];

        foreach ($this->stored() as $slug => $entry) {
            $check = self::checkFrom($entry);

            if ($check !== null) {
                $checks[(string) $slug] = $check;
            }
        }

        return $checks;
    }

    /**
     * Seconds from one check of a site to the next, by its last result; 0
     * when it has none yet.
     *
     * @param  SiteCheck|null  $check
     */
    public function intervalFor(?array $check): int
    {
        if ($check === null) {
            return 0;
        }

        if ($check['reachable'] || now()->getTimestamp() - $check['since'] >= self::SLOW_DOWN_AFTER_SECONDS) {
            return self::REACHABLE_SECONDS;
        }

        return self::UNREACHABLE_SECONDS;
    }

    /**
     * The stored entry for a new result: $previous as it is when the result
     * is the same, a new one since now when it changed.
     *
     * @return array<string, mixed>
     */
    private function entry(mixed $previous, bool $reachable, ?int $status, ?Message $error, bool $failed): array
    {
        $check = self::checkFrom($previous);

        if (is_array($previous) && $check !== null
            && $check['reachable'] === $reachable && $check['status'] === $status && $check['failed'] === $failed) {
            return $previous;
        }

        return [
            'reachable' => $reachable,
            'status' => $status,
            'error' => $error?->toArray(),
            'failed' => $failed,
            'since' => now()->getTimestamp(),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function stored(): array
    {
        return JsonFile::read($this->paths->siteChecks());
    }

    /**
     * Write $entries, unless they are what the file already holds ($stored).
     *
     * @param  array<array-key, mixed>  $entries
     * @param  array<array-key, mixed>  $stored
     */
    private function write(array $entries, array $stored): bool
    {
        if ($entries === $stored) {
            return false;
        }

        $this->paths->ensure();
        JsonFile::write($this->paths->siteChecks(), $entries);

        return true;
    }

    /**
     * @return Probe|null
     */
    private static function probeFrom(mixed $printed): ?array
    {
        if (! is_array($printed) || ! is_bool($printed['reachable'] ?? null)) {
            return null;
        }

        $status = $printed['status'] ?? null;

        return [
            'reachable' => $printed['reachable'],
            'status' => is_int($status) ? $status : null,
            'error' => Message::fromArray($printed['error'] ?? null),
        ];
    }

    /**
     * @return SiteCheck|null
     */
    private static function checkFrom(mixed $stored): ?array
    {
        $probe = self::probeFrom($stored);

        if ($probe === null || ! is_array($stored) || ! is_bool($stored['failed'] ?? null) || ! is_int($stored['since'] ?? null)) {
            return null;
        }

        return [...$probe, 'failed' => $stored['failed'], 'since' => $stored['since']];
    }
}
