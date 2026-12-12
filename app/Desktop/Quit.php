<?php

namespace App\Desktop;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use Carbon\CarbonImmutable;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\MenuBar;
use Native\Desktop\Facades\Notification;

/**
 * Quitting from the menu bar stops every project, add-on and the router while
 * the app is still open, so every window shows the progress. The request is a
 * flag file that the supervisor picks up; it quits the app once the teardown
 * finished. ⌘Q and the Dock quit at once instead, and the watchdog tears
 * down in the background.
 */
class Quit
{
    /**
     * A request older than this no longer counts: it outlasts the longest
     * the supervisor waits for the teardown and then for the app to quit,
     * so only a request left behind by a supervisor that died expires.
     */
    public const EXPIRES_AFTER_SECONDS = 300;

    public function __construct(
        private readonly Paths $paths,
        private readonly Dockyard $dockyard,
        private readonly Localization $localization,
    ) {}

    /**
     * Quit right away when there is nothing to stop (or teardown on quit is
     * off); otherwise ask the supervisor to stop everything first.
     */
    public function request(): void
    {
        if ($this->pending()) {
            return;
        }

        if (! $this->dockyard->teardownOnQuit() || ! $this->dockyard->hasAnythingToTearDown()) {
            App::quit();

            return;
        }

        JsonFile::write($this->paths->quitRequest(), ['requested_at' => now()->toIso8601String()]);
        MenuBar::label(__('Quitting…'));
    }

    /**
     * Whether a quit was requested and has not expired. A request without
     * its time does not count.
     */
    public function pending(): bool
    {
        $requestedAt = JsonFile::read($this->paths->quitRequest())['requested_at'] ?? null;

        if (! is_string($requestedAt)) {
            return false;
        }

        $requestedAt = rescue(fn () => CarbonImmutable::parse($requestedAt), report: false);

        return $requestedAt !== null && $requestedAt->greaterThan(now()->subSeconds(self::EXPIRES_AFTER_SECONDS));
    }

    /**
     * The teardown failed or the app did not quit: Dockyard stays open and a
     * notification says why, in the language chosen at that moment (the
     * supervisor calls it and outlives a change).
     */
    public function cancel(Message $reason): void
    {
        $this->clear();
        MenuBar::label('');
        $this->localization->apply();
        Notification::title(__('Dockyard is still open'))->message($reason->localized())->show();
    }

    public function clear(): void
    {
        @unlink($this->paths->quitRequest());
    }
}
