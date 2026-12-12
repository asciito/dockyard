<?php

namespace App\Livewire\Projects\Show;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationLabel;
use App\View\PathMask;
use Illuminate\Contracts\View\View;

/**
 * The Caddy tab: the site Dockyard generates for the project and the
 * user's own directives, which are checked before they are applied.
 */
class Caddy extends Tab
{
    /**
     * Open the user's custom Caddy directives (created from a template).
     */
    public function editSite(Dockyard $dockyard): void
    {
        $this->attempt(fn () => $dockyard->openInEditor($dockyard->editableSite($this->slug)));
    }

    public function applySite(): void
    {
        $this->operateOnProject(OperationLabel::ApplyingCaddyConfiguration, ['dockyard:apply', '--', $this->slug]);
    }

    public function render(Dockyard $dockyard): View
    {
        $project = $this->project();
        $docker = $dockyard->isDockerAvailable();
        $custom = $dockyard->customizations($project)['site'];

        return view('livewire.projects.show.caddy', [
            'project' => $project,
            'sitesFolder' => PathMask::mask($dockyard->sitesFolder()),
            'customPath' => PathMask::mask($dockyard->customSitePath($project->slug)),
            'site' => $dockyard->siteConfig($project),
            'routerRunning' => $docker && $dockyard->isRouterRunning(),
            'custom' => $custom,
            'customStatus' => $this->customStatus($custom),
            'canApply' => $custom['pending'] && ! $this->busy && $docker,
            'poll' => $this->poll(),
        ]);
    }

    /**
     * The badge of the user's directives: its text and its tone.
     *
     * @param  array{exists: bool, applied: bool, pending: bool, contents: string|null}  $custom
     * @return array{label: string, tone: string}
     */
    private function customStatus(array $custom): array
    {
        [$label, $tone] = match (true) {
            $custom['pending'] => [__('Unapplied changes'), 'warning'],
            $custom['applied'] => [__('Applied'), 'success'],
            $custom['exists'] => [__('No directives'), 'neutral'],
            default => [__('Not created'), 'neutral'],
        };

        return ['label' => $label, 'tone' => $tone];
    }
}
