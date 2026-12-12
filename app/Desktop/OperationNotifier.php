<?php

namespace App\Desktop;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Events\OperationNotificationClicked;
use App\View\OperationOutcome;
use Carbon\CarbonInterface;
use Native\Desktop\Facades\Notification;

/**
 * Announces with a system notification how an operation launched from the
 * app ended, when the main window is not in front to show it. Operations
 * launched from the terminal, cancelled ones and those that ended before
 * the supervisor started are not announced. Each notification is written in
 * the language chosen at that moment: the supervisor outlives a change.
 */
class OperationNotifier
{
    private CarbonInterface $since;

    /**
     * The last run of each operation already announced (or skipped), by
     * key: its start. An operation's file holds only its last run, so the
     * older ones, and the keys whose file is gone, are forgotten.
     *
     * @var array<string, string>
     */
    private array $seen = [];

    public function __construct(
        private readonly Operations $operations,
        private readonly Dockyard $dockyard,
        private readonly MainWindow $window,
        private readonly Localization $localization,
    ) {
        $this->since = now()->startOfSecond();
    }

    public function announceFinished(): void
    {
        $states = $this->operations->states();
        $this->seen = array_intersect_key($this->seen, $states);

        foreach ($states as $value => $state) {
            if (! $this->isNew($state)) {
                continue;
            }

            $run = (string) $state->startedAt?->toIso8601String();

            if (($this->seen[$value] ?? null) === $run) {
                continue;
            }

            $this->seen[$value] = $run;

            if (! $this->window->isInFront()) {
                $this->announce(OperationKey::parse($value), $state);
            }
        }
    }

    /**
     * Whether the operation is one to announce: launched from the app, with
     * a label, ended with a result since the supervisor started. The launch
     * is announced only when something failed: opening Dockyard is not news.
     */
    private function isNew(OperationState $state): bool
    {
        return $state->notify
            && $state->label !== null
            && $state->successful !== null
            && ($state->label !== OperationLabel::StartingDockyard || $state->failed())
            && $state->finishedAt?->greaterThanOrEqualTo($this->since) === true;
    }

    private function announce(OperationKey $key, OperationState $state): void
    {
        $this->localization->apply();

        $outcome = OperationOutcome::of($key, $state, $this->dockyard);

        if ($outcome === null) {
            return;
        }

        $notification = Notification::title($outcome->title)
            ->reference($key->value())
            ->event(OperationNotificationClicked::class);

        if ($outcome->detail !== null) {
            $notification->message($outcome->detail);
        }

        rescue(fn () => $notification->show(), report: false);
    }
}
