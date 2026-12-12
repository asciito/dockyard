<?php

namespace App\Desktop\Supervision;

use App\Desktop\ChangeWatcher;
use App\Desktop\OperationNotifier;
use App\Events\StateChanged;

/**
 * Tells every window when something changed, by broadcasting StateChanged,
 * and announces the operations that ended.
 */
class ChangeBroadcaster
{
    /** At most one broadcast per this many milliseconds; later changes go out once it passes. */
    private const COOLDOWN_MS = 1000;

    /**
     * Starts set: the first check only takes the baseline, and a window
     * opened before it may have missed a change made meanwhile (the launch
     * the app just dispatched). One notice makes every window read again.
     */
    private bool $dirty = true;

    private int $quietUntil = 0;

    public function __construct(
        private readonly ChangeWatcher $watcher,
        private readonly OperationNotifier $notifier,
    ) {}

    /**
     * A broadcast that fails leaves the change pending: it goes out again
     * once the cooldown passes.
     */
    public function tick(): void
    {
        $this->dirty = $this->watcher->changed() || $this->dirty;
        $now = now()->getTimestampMs();

        if (! $this->dirty || $now < $this->quietUntil) {
            return;
        }

        $this->quietUntil = $now + self::COOLDOWN_MS;
        $this->dirty = ! $this->broadcast();

        rescue(fn () => $this->notifier->announceFinished());
    }

    public function stop(): void
    {
        $this->watcher->stop();
    }

    /**
     * Whether the windows were told; a failure is reported.
     */
    private function broadcast(): bool
    {
        return rescue(function () {
            event(new StateChanged);

            return true;
        }, false);
    }
}
