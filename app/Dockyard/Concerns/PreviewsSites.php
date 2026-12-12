<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Projects\SiteChecks;
use App\Dockyard\Support\Message;
use App\Models\Project;

/**
 * Dockyard's API for a project's site: its URL, whether it answers and its
 * thumbnail. Only Dockyard uses it: it calls Dockyard's collaborators.
 *
 * @phpstan-import-type SiteCheck from SiteChecks
 */
trait PreviewsSites
{
    /**
     * The site's address through the router, with the scheme it is served
     * on and the router's port when it is not the default.
     */
    public function url(Project $project): string
    {
        return $this->preview->url($project);
    }

    /**
     * Whether the project's own app answers through the router, as the
     * browser would reach it.
     *
     * @return array{reachable: bool, status: int|null, error: Message|null}
     */
    #[Slow]
    public function probe(Project $project): array
    {
        return $this->preview->probe($project);
    }

    /**
     * Whether the apps of $projects answer, asking them all at once.
     *
     * @param  list<Project>  $projects
     * @return array<string, array{reachable: bool, status: int|null, error: Message|null}> by slug
     */
    #[Slow]
    public function probeMany(array $projects): array
    {
        return $this->preview->probeMany($projects);
    }

    /**
     * Publish, for the windows, what `dockyard:probe` printed for the sites
     * of $slugs; a site it printed nothing for counts as not checked.
     * Nothing is written when no result changed. Returns whether it wrote.
     *
     * @param  list<string>  $slugs
     */
    public function publishSiteChecks(array $slugs, string $output): bool
    {
        return $this->siteChecks->recordOutput($slugs, $output);
    }

    /**
     * Publish that the sites of $slugs could not be checked. Returns whether
     * it wrote.
     *
     * @param  list<string>  $slugs
     */
    public function failSiteChecks(array $slugs): bool
    {
        return $this->siteChecks->recordFailed($slugs);
    }

    /**
     * Forget the published checks of every site but those of $slugs.
     * Returns whether it wrote.
     *
     * @param  list<string>  $slugs
     */
    public function keepOnlySiteChecks(array $slugs): bool
    {
        return $this->siteChecks->keepOnly($slugs);
    }

    /**
     * The last check of the project's site that the supervisor published,
     * or null when there is none or it is stale. Never requests the site.
     *
     * @return SiteCheck|null
     */
    public function siteCheck(Project $project): ?array
    {
        return $this->siteChecks->current()[$project->slug] ?? null;
    }

    /**
     * Seconds from one check of a site to the next, by its last check.
     *
     * @param  SiteCheck|null  $check
     */
    public function siteCheckInterval(?array $check): int
    {
        return $this->siteChecks->intervalFor($check);
    }

    /**
     * Capture the site's thumbnail while the app answers, and return the
     * image's path.
     *
     * @throws DockyardException when the site does not answer
     */
    #[Slow]
    public function snapshot(string $slug, ?callable $output = null): string
    {
        return $this->preview->snapshot($slug, $output);
    }

    /**
     * Capture the thumbnails of $projects in one browser run, without
     * probing them: the caller checked that they answer. A failed capture
     * does not stop the others; a project already being captured is left
     * out of the result.
     *
     * @param  list<Project>  $projects
     * @return array<string, string|null> slug => why its capture failed, or null when it was saved
     *
     * @throws DockyardException when the capture image cannot be built or the run fails before capturing any site
     */
    #[Slow]
    public function snapshotMany(array $projects, ?callable $output = null): array
    {
        return $this->preview->snapshotMany($projects, $output);
    }

    /**
     * The thumbnail's path and when it was taken (a Unix timestamp), or null
     * when there is none.
     *
     * @return array{path: string, updated_at: int}|null
     */
    public function thumbnail(Project $project): ?array
    {
        return $this->preview->thumbnail($project);
    }

    /**
     * Whether the thumbnail is due for a refresh, by the
     * `thumbnail_interval` setting.
     */
    public function thumbnailIsStale(Project $project): bool
    {
        return $this->preview->thumbnailIsStale($project);
    }
}
