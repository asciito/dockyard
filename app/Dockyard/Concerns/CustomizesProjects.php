<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Operations\Slow;
use App\Dockyard\Support\Message;
use App\Models\Project;

/**
 * Dockyard's API for the user's own Compose override and Caddy directives.
 * Only Dockyard uses it: it calls Dockyard's collaborators.
 */
trait CustomizesProjects
{
    /**
     * The folder of the Caddy sites Dockyard generates.
     */
    public function sitesFolder(): string
    {
        return $this->paths->sites();
    }

    /**
     * Where the user's custom Caddy directives of a project live.
     */
    public function customSitePath(string $slug): string
    {
        return $this->paths->customSite($slug);
    }

    /**
     * Where the user's custom Compose override of a project lives.
     */
    public function customOverridePath(string $slug): string
    {
        return $this->paths->customOverride($slug);
    }

    /**
     * Where the compose file Dockyard generates for a project lives.
     */
    public function generatedComposePath(string $slug): string
    {
        return $this->paths->generatedCompose($slug);
    }

    /**
     * The user's custom Compose override, created from a template when
     * missing, to open in their editor.
     */
    public function editableOverride(string $slug): string
    {
        return $this->projectCompose->editableOverride($slug);
    }

    /**
     * The user's custom Caddy directives, created from a template when
     * missing, to open in their editor. They are applied with applyCustomSite().
     */
    public function editableSite(string $slug): string
    {
        return $this->customSite->ensure(Project::findBySlugOrFail($slug));
    }

    /**
     * Apply the user's Caddy directives: install them as the copy the site
     * imports, validate the whole configuration in a throwaway container and
     * reload Caddy. When Caddy rejects it, the previous copy is restored, so
     * the router never loads a broken site.
     */
    #[Slow]
    public function applyCustomSite(string $slug, ?callable $output = null): Project
    {
        return $this->customSite->apply($slug, $output);
    }

    /**
     * State of the user's customizations, for the UI.
     *
     * @return array{override: array{exists: bool, active: bool, error: Message|null, contents: string|null}, site: array{exists: bool, applied: bool, pending: bool, contents: string|null}}
     */
    public function customizations(Project $project): array
    {
        $override = $this->custom->contents($project->slug);
        $site = $this->customSite->contents($project->slug);

        return [
            'override' => [
                'exists' => $override !== null,
                'active' => $this->custom->activeFile($project->slug) !== null,
                'error' => $this->custom->error($project->slug),
                'contents' => $override,
            ],
            'site' => [
                'exists' => $site !== null,
                'applied' => $this->customSite->isApplied($project->slug),
                'pending' => $this->customSite->hasPending($project->slug),
                'contents' => $site,
            ],
        ];
    }
}
