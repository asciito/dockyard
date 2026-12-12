<?php

namespace App\Desktop;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\FileLock;
use Illuminate\Contracts\Process\InvokedProcess;

/**
 * Keeps the shared Docker status (`state/_docker.json`) up to date from the
 * supervisor, so the windows can read it instead of asking Docker. It lists
 * the containers when it starts, when `docker events` reports a change,
 * when Docker goes away or comes back, and once a minute: uptimes ("Up 3
 * minutes") and health checks change without an event.
 *
 * The listing runs in the background, so a Docker that hangs never stalls
 * the supervisor; one that takes longer than LISTING_TIMEOUT_SECONDS counts
 * as Docker not answering. Once Docker answered, one listing that fails
 * (a timeout is typical when the Mac wakes up) is tried again after
 * RECONNECT_SECONDS, and only the next one in a row that fails publishes it
 * as down. Only the supervisor that holds the status lock publishes.
 */
class DockerStatusPublisher
{
    /** Seconds between attempts to reconnect to Docker while it is down. */
    private const RECONNECT_SECONDS = 10;

    private const REFRESH_SECONDS = 60;

    private const LISTING_TIMEOUT_SECONDS = 15;

    /** Listings in a row that must fail before Docker that answered counts as down. */
    private const FAILED_LISTINGS_BEFORE_DOWN = 2;

    /**
     * How much `docker events` may print before it is replaced: the process
     * keeps everything it printed, and Laravel offers no way to clear it.
     */
    private const EVENTS_OUTPUT_LIMIT_BYTES = 64 * 1024;

    /** The number of SIGTERM, which is what the signal() of a process takes. */
    private const TERMINATE = 15;

    private ?FileLock $lock = null;

    private ?InvokedProcess $events = null;

    /** What `docker events` printed since it started. */
    private int $eventsOutputBytes = 0;

    private int $reconnectAt = 0;

    private ?InvokedProcess $listing = null;

    private int $listingDeadline = 0;

    /** Whether something happened since the last listing started. */
    private bool $due = true;

    private int $refreshAt = 0;

    /** Whether the last status published says Docker answers. */
    private bool $answering = false;

    /** Listings in a row that failed since Docker last answered. */
    private int $failedListings = 0;

    /** When the listing that follows a failed one may start: nothing starts it sooner. */
    private int $retryAt = 0;

    public function __construct(private readonly Dockyard $dockyard) {}

    public function tick(): void
    {
        $this->lock ??= $this->dockyard->holdDockerStatus();

        if ($this->lock === null) {
            return;
        }

        $this->followEvents();
        $this->startListingWhenDue();
        $this->collectListing();
    }

    /**
     * Whether this supervisor publishes the status: it holds the lock.
     */
    public function publishing(): bool
    {
        return $this->lock !== null;
    }

    /**
     * End the processes it started and let the lock go: from then on the
     * published status is stale.
     */
    public function stop(): void
    {
        foreach ([$this->events, $this->listing] as $process) {
            if ($process?->running()) {
                rescue(fn () => $process->signal(self::TERMINATE), report: false);
            }
        }

        $this->events = null;
        $this->listing = null;

        $this->lock?->release();
        $this->lock = null;
    }

    /**
     * Any container event calls for a new listing, and so does `docker
     * events` ending, which it does when Docker goes away, or starting
     * again. While Docker is down it is restarted every few seconds, and
     * past EVENTS_OUTPUT_LIMIT_BYTES it is replaced at once: the listing
     * that follows covers what happened in between.
     */
    private function followEvents(): void
    {
        if ($this->events?->running()) {
            $output = $this->events->latestOutput();
            $this->due = $output !== '' || $this->due;
            $this->eventsOutputBytes += strlen($output);

            if ($this->eventsOutputBytes > self::EVENTS_OUTPUT_LIMIT_BYTES) {
                rescue(fn () => $this->events->signal(self::TERMINATE), report: false);
                $this->startEvents();
            }

            return;
        }

        $now = now()->getTimestamp();

        if ($this->events !== null) {
            $this->events = null;
            $this->due = true;
            $this->reconnectAt = $now + self::RECONNECT_SECONDS;

            return;
        }

        if ($now < $this->reconnectAt) {
            return;
        }

        $this->startEvents();
    }

    private function startEvents(): void
    {
        $this->reconnectAt = now()->getTimestamp() + self::RECONNECT_SECONDS;
        $this->events = rescue(fn () => $this->dockyard->containerEvents(), report: false);
        $this->eventsOutputBytes = 0;
        $this->due = true;
    }

    private function collectListing(): void
    {
        if ($this->listing === null) {
            return;
        }

        if ($this->listing->running()) {
            if (now()->getTimestamp() >= $this->listingDeadline) {
                rescue(fn () => $this->listing->signal(self::TERMINATE), report: false);
                $this->listing = null;
                $this->listingFailed();
            }

            return;
        }

        $result = rescue(fn () => $this->listing->wait(), report: false);
        $this->listing = null;

        if ($result?->successful()) {
            $this->answering = true;
            $this->failedListings = 0;
            $this->publish($result->output());
        } else {
            $this->listingFailed();
        }
    }

    /**
     * A listing that did not answer publishes Docker as down, unless Docker
     * answered until now and fewer than FAILED_LISTINGS_BEFORE_DOWN failed in
     * a row: then another one runs after RECONNECT_SECONDS.
     */
    private function listingFailed(): void
    {
        if ($this->answering && ++$this->failedListings < self::FAILED_LISTINGS_BEFORE_DOWN) {
            $this->retryAt = now()->getTimestamp() + self::RECONNECT_SECONDS;
            $this->refreshAt = $this->retryAt;

            return;
        }

        $this->answering = false;
        $this->publish(null);
    }

    /**
     * One listing at a time: what happens while one runs waits for the
     * next. After a failed listing, not even an event starts the next one
     * before the retry is due.
     */
    private function startListingWhenDue(): void
    {
        $now = now()->getTimestamp();

        if ($this->listing !== null || $now < $this->retryAt || (! $this->due && $now < $this->refreshAt)) {
            return;
        }

        $this->due = false;
        $this->refreshAt = $now + self::REFRESH_SECONDS;
        $this->listingDeadline = $now + self::LISTING_TIMEOUT_SECONDS;
        $this->listing = rescue(fn () => $this->dockyard->startListingContainers(), report: false);

        if ($this->listing === null) {
            $this->listingFailed();
        }
    }

    /**
     * @param  string|null  $listing  what the listing printed, or null when Docker did not answer
     */
    private function publish(?string $listing): void
    {
        rescue(fn () => $this->dockyard->publishDockerStatus($listing));
    }
}
