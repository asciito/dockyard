<?php

namespace App\Desktop\Supervision;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Settings;
use App\Models\Project;
use Carbon\CarbonInterface;

/**
 * Once a minute, start a capture run when a running project's thumbnail is
 * due, at most once per interval. Whether a project runs comes from the
 * published status; Docker and the sites are left to the run, which skips
 * the sites that do not answer: asking them here would hold up the tick.
 * Nothing starts while no running project has a thumbnail due: a run
 * rewrites its state, and every window would refresh for nothing.
 */
class ThumbnailSchedule
{
    private const CHECK_SECONDS = 60;

    private ?CarbonInterface $nextCheck = null;

    /**
     * When the last capture run started. A run that fails leaves its
     * thumbnails due; none starts again before the interval passes.
     */
    private ?CarbonInterface $lastRun = null;

    public function __construct(
        private readonly Operations $operations,
        private readonly Settings $settings,
        private readonly Dockyard $dockyard,
    ) {}

    public function tick(): void
    {
        $this->nextCheck ??= now()->addSeconds(self::CHECK_SECONDS);

        if (now()->lessThan($this->nextCheck)) {
            return;
        }

        $this->nextCheck = now()->addSeconds(self::CHECK_SECONDS);
        $minutes = $this->settings->thumbnailInterval();

        if ($minutes <= 0
            || $this->lastRun?->greaterThan(now()->subMinutes($minutes))
            || $this->operations->state(OperationKey::thumbnails())->running
            || ! $this->anyThumbnailIsStale()) {
            return;
        }

        $this->lastRun = now();

        $this->operations->dispatch(OperationKey::thumbnails(), OperationLabel::UpdatingThumbnails, ['dockyard:snapshot', '--all', '--stale']);
    }

    /**
     * Whether some project with a running container in the published status
     * has its thumbnail due. It reads only that status, the registry and the
     * thumbnails' files.
     */
    private function anyThumbnailIsStale(): bool
    {
        return rescue(
            function () {
                $running = $this->dockyard->publishedRunningComposeProjects();

                return $this->dockyard->projects()->contains(fn (Project $project) => in_array($project->composeProjectName(), $running, true)
                    && $this->dockyard->thumbnailIsStale($project));
            },
            false,
            report: false,
        );
    }
}
