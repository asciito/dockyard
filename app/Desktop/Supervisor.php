<?php

namespace App\Desktop;

use App\Desktop\Supervision\AppWatchdog;
use App\Desktop\Supervision\BuildCacheSchedule;
use App\Desktop\Supervision\ChangeBroadcaster;
use App\Desktop\Supervision\MachineDropRecovery;
use App\Desktop\Supervision\MenuBarQuit;
use App\Desktop\Supervision\SiteCheckSchedule;
use App\Desktop\Supervision\ThumbnailSchedule;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Settings;

/**
 * The work of `dockyard:supervise` while the app runs, one tick at a time:
 * publish what Docker runs, start the Dockyard machine again when it drops,
 * check whether the sites of the running projects answer, broadcast
 * StateChanged when something changed (and announce the operations that
 * ended), capture the thumbnails that are due, clean the build cache of the
 * Dockyard machine and carry out a quit requested from the menu bar (stop
 * everything, then quit). Each job is its own class; this one runs them in
 * order and starts the watchdog (AppWatchdog) that tears everything down
 * once the app is gone.
 */
class Supervisor
{
    public function __construct(
        private readonly DockerStatusPublisher $dockerStatus,
        private readonly MachineDropRecovery $machineRecovery,
        private readonly SiteCheckSchedule $siteChecks,
        private readonly ChangeBroadcaster $changes,
        private readonly ThumbnailSchedule $thumbnails,
        private readonly BuildCacheSchedule $buildCache,
        private readonly MenuBarQuit $menuBarQuit,
        private readonly AppWatchdog $watchdog,
        private readonly Quit $quit,
        private readonly Operations $operations,
        private readonly Settings $settings,
    ) {}

    /**
     * Start the watchdog that stops everything once the app is gone (see
     * AppWatchdog::guard()).
     */
    public function guard(): bool
    {
        return $this->watchdog->guard();
    }

    /**
     * Whether the app is still there (see AppWatchdog::appIsRunning()).
     */
    public function appIsRunning(): bool
    {
        return $this->watchdog->appIsRunning();
    }

    /**
     * The Docker status and the site checks go before the broadcast: a
     * change they write is broadcast in the same tick.
     */
    public function tick(): void
    {
        $this->dockerStatus->tick();
        $this->machineRecovery->tick(quitting: $this->menuBarQuit->inProgress());
        $this->siteChecks->tick(publishing: $this->dockerStatus->publishing());
        $this->changes->tick();
        $this->thumbnails->tick();
        $this->buildCache->tick();
        $this->menuBarQuit->tick();
    }

    public function stop(): void
    {
        $this->buildCache->stop();
        $this->siteChecks->stop();
        $this->dockerStatus->stop();
        $this->changes->stop();
    }

    /**
     * The app is gone (⌘Q, the Dock, logging out, a crash). Unless it quit from
     * the menu bar, which stops everything first (or is still doing it), the
     * teardown runs in the background.
     */
    public function shutdown(): string
    {
        if ($this->quit->pending()) {
            return 'The app quit from the menu bar, which stops everything first.';
        }

        if (! $this->settings->teardownOnQuit()) {
            return 'Teardown on quit is disabled; leaving projects running.';
        }

        $this->operations->dispatch(OperationKey::teardown(), OperationLabel::StoppingEverything, ['dockyard:teardown']);

        return 'Tearing everything down in the background.';
    }
}
