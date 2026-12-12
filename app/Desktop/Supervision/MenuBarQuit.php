<?php

namespace App\Desktop\Supervision;

use App\Desktop\Quit;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use Carbon\CarbonInterface;
use Native\Desktop\Facades\App;

/**
 * Carries out a quit requested from the menu bar: stop everything, then
 * quit the app. A teardown that fails or takes too long, or an app that
 * does not quit in time, cancels the quit and keeps the app open.
 */
class MenuBarQuit
{
    /** Longest wait for the teardown before a requested quit gives up. */
    private const TEARDOWN_TIMEOUT_SECONDS = 180;

    /** Longest wait for the app to exit after asking it to quit. */
    private const EXIT_TIMEOUT_SECONDS = 30;

    /** Null while no quit is being carried out. */
    private ?QuitPhase $phase = null;

    private ?CarbonInterface $deadline = null;

    public function __construct(
        private readonly Quit $quit,
        private readonly Operations $operations,
    ) {}

    public function tick(): void
    {
        match ($this->phase) {
            null => $this->startTeardownIfRequested(),
            QuitPhase::Stopping => $this->quitOnceStopped(),
            QuitPhase::Quitting => $this->giveUpIfStillOpen(),
        };
    }

    /**
     * Whether a requested quit is being carried out.
     */
    public function inProgress(): bool
    {
        return $this->phase !== null;
    }

    private function startTeardownIfRequested(): void
    {
        if (! $this->quit->pending()) {
            return;
        }

        $this->operations->dispatch(OperationKey::teardown(), OperationLabel::StoppingEverything, ['dockyard:teardown']);
        $this->phase = QuitPhase::Stopping;
        $this->deadline = now()->addSeconds(self::TEARDOWN_TIMEOUT_SECONDS);
    }

    private function quitOnceStopped(): void
    {
        $teardown = $this->operations->state(OperationKey::teardown());

        if ($teardown->running) {
            if (now()->greaterThanOrEqualTo($this->deadline)) {
                $this->abort(new Message('Stopping all is taking too long. Quit again from the :tray.', ['tray' => new Message('menu bar')]));
            }

            return;
        }

        if ($teardown->successful !== true) {
            $this->abort(new Message('Could not stop everything. Check the error in Settings → Maintenance.'));

            return;
        }

        $this->phase = QuitPhase::Quitting;
        $this->deadline = now()->addSeconds(self::EXIT_TIMEOUT_SECONDS);

        rescue(fn () => App::quit());
    }

    private function giveUpIfStillOpen(): void
    {
        if (now()->greaterThanOrEqualTo($this->deadline)) {
            $this->abort(new Message('Everything stopped, but the app did not quit. Quit again from the :tray.', ['tray' => new Message('menu bar')]));
        }
    }

    private function abort(Message $reason): void
    {
        $this->phase = null;
        $this->deadline = null;

        rescue(fn () => $this->quit->cancel($reason));
    }
}
