<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Models\Project;

/**
 * Captures the thumbnail of a project's site with Playwright, or of every
 * project with running containers (--all); --stale skips the recent ones.
 * Only a site that answers is captured. It holds the thumbnail (or, with
 * --all, the thumbnails) the way the app's capture does.
 */
class SnapshotCommand extends DockyardCommand
{
    protected $signature = 'dockyard:snapshot
        {--all : Every registered project with running containers}
        {--stale : Skip projects whose thumbnail is newer than the configured interval}';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Capture a thumbnail of a project site (only while the app answers)';

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Thumbnails updated', function () use ($dockyard) {
            if (! $this->option('all')) {
                $project = $this->project();
                $this->hold(OperationKey::thumbnail($project->slug), "the thumbnail of {$project->name}");

                if ($this->option('stale') && ! $dockyard->thumbnailIsStale($project)) {
                    $this->components->info("The thumbnail of {$project->name} is up to date.");

                    return 'Thumbnail up to date';
                }

                $this->streaming("Capturing the thumbnail of {$project->name}", fn (callable $output) => $dockyard->snapshot($project->slug, $output));
                $this->components->info("Captured {$project->name}.");

                return "Thumbnail of {$project->name} updated";
            }

            $this->hold(OperationKey::thumbnails(), 'the thumbnails');

            return $this->captureAllDue($dockyard);
        });
    }

    /**
     * Unattended mode (--all): stopped or unreachable projects are skipped
     * without failing the run, and the others are captured in one browser
     * run. A failed capture fails the run, after the others are saved.
     */
    private function captureAllDue(Dockyard $dockyard): string
    {
        $due = $dockyard->projects()->filter(fn (Project $project) => $this->isDue($dockyard, $project))->values()->all();
        $errors = $this->streaming('Updating the thumbnails', fn (callable $output) => $dockyard->snapshotMany($due, $output));

        foreach ($errors as $slug => $error) {
            $this->line($error === null ? "  {$slug}: captured" : "  {$slug}: failed, {$error}");
        }

        $failed = array_keys(array_filter($errors, fn (?string $error) => $error !== null));

        if ($failed !== []) {
            throw new DockyardException('Some thumbnails could not be captured: :names.', ['names' => implode(', ', $failed)]);
        }

        return count($errors).' thumbnail(s) updated';
    }

    private function isDue(Dockyard $dockyard, Project $project): bool
    {
        if ($this->option('stale') && ! $dockyard->thumbnailIsStale($project)) {
            return false;
        }

        if ($dockyard->status($project)->running === 0) {
            $this->line("  {$project->slug}: not running, skipped");

            return false;
        }

        if (! $dockyard->probe($project)['reachable']) {
            $this->line("  {$project->slug}: not reachable, skipped");

            return false;
        }

        return true;
    }
}
