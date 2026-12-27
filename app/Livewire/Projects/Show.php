<?php

namespace App\Livewire\Projects;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\ContainerStatus;
use App\Dockyard\Support\RunState;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\ShowsDockerCallout;
use App\Livewire\ContainerLogs;
use App\Livewire\Projects\Show\Tab;
use App\Models\Project;
use App\View\LocalTime;
use App\View\SiteBadge;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The project page: its header (state, site, lifecycle actions), the
 * Docker callout while Docker does not answer, the notices of its last
 * operation and its tabs. Each tab is a component of its own
 * (Show\Overview, Show\Services, Show\Compose, Show\Activity, Show\Caddy,
 * and the container logs) that is mounted only while it is on screen, so a poll
 * reads what the page shows and nothing else.
 */
class Show extends Component
{
    use InteractsWithDesktop;
    use ShowsDockerCallout;

    /** The tabs of the page, by the name in the address (`?tab=`). An unknown one shows the first. */
    public const TABS = ['overview', 'services', 'compose', 'logs', 'activity', 'routing'];

    #[Locked]
    public string $slug;

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    /** Whether the dialog that changes the project's domain is open. */
    public bool $renaming = false;

    public string $newName = '';

    /**
     * The slug a domain change running in the background will give the
     * project: once the old one is gone, the page moves there.
     */
    #[Locked]
    public ?string $renamedTo = null;

    /** The project, read once per request. */
    private ?Project $project = null;

    public function mount(string $slug, Dockyard $dockyard): void
    {
        abort_if($dockyard->project($slug) === null, 404);

        $this->slug = $slug;
    }

    /**
     * On every request after the first (a poll, a notice, an action): when
     * the project is gone (removed here, in another window or from the
     * CLI), go back to the list, or to its new slug after a domain change.
     */
    public function hydrate(Dockyard $dockyard): void
    {
        $this->project = $dockyard->project($this->slug);

        if ($this->project !== null) {
            return;
        }

        $this->skipRender();
        $renamed = $this->renamedTo !== null ? $dockyard->project($this->renamedTo) : null;

        if ($renamed === null) {
            $this->redirectRoute('projects.index', navigate: true);

            return;
        }

        $this->notify(__(':name is now at :domain', ['name' => $renamed->name, 'domain' => $renamed->domain()]));
        $this->redirectRoute('projects.show', $renamed->slug, navigate: true);
    }

    /**
     * A tab started an operation: show it in the header at once.
     */
    #[On(Tab::OPERATION_STARTED)]
    public function showOperation(): void {}

    public function start(): void
    {
        $this->controlProject($this->slug, OperationLabel::Starting);
    }

    public function stop(): void
    {
        $this->controlProject($this->slug, OperationLabel::Stopping);
    }

    public function restart(): void
    {
        $this->controlProject($this->slug, OperationLabel::Restarting);
    }

    public function openRename(): void
    {
        $this->resetValidation('newName');
        $this->newName = $this->project()->name;
        $this->renaming = true;
    }

    /**
     * Give the project the name in the dialog, and with it its new domain.
     * A refused name stays in the dialog with the reason on the field; the
     * change itself runs in the background, since it stops the containers.
     */
    public function rename(Dockyard $dockyard): void
    {
        $this->validate(['newName' => ['required', 'string', 'max:'.Project::MAX_NAME_LENGTH]], [], ['newName' => __('new name')]);

        try {
            $newSlug = $dockyard->assertCanRename($this->slug, $this->newName);
        } catch (DockyardException $e) {
            $this->addError('newName', $e->localized());

            return;
        }

        $this->renaming = false;
        $this->renamedTo = $newSlug === $this->slug ? null : $newSlug;

        $this->operate(OperationKey::project($this->slug), OperationLabel::ChangingDomain, [
            'dockyard:rename', '--', $this->newName, $this->slug,
        ]);
    }

    public function render(Dockyard $dockyard, Operations $operations, LocalTime $localTime): View
    {
        $project = $this->project();
        $report = $dockyard->inspect($project);
        $operation = $operations->state(OperationKey::project($this->slug));
        $warned = $operation->warned();
        $docker = $dockyard->isDockerAvailable();
        $status = $dockyard->status($project);
        $state = $status->state;

        return view('livewire.projects.show', [
            'project' => $project,
            'stack' => $dockyard->stack($project),
            'url' => $dockyard->url($project),
            'secured' => $dockyard->isSecured($project),
            'active' => in_array($this->tab, self::TABS, true) ? $this->tab : 'overview',
            'state' => $state,
            'note' => $operation->running ? null : $status->stoppedByUserNote(),
            'shared' => $dockyard->currentShare($project) !== null,
            'site' => $this->siteBadge($dockyard, $project, $status, $localTime),
            'operation' => $operation,
            'busy' => $operation->running,
            'failed' => $operation->failed(),
            'warned' => $warned,
            'caNeedsTrust' => $warned && $dockyard->caNeedsTrust(),
            'composeErrors' => $report->errors,
            'serviceWarnings' => $report->warnings !== $report->composeWarnings,
            'lifecycle' => $docker && ! $operation->running,
            'dockerCallout' => $docker ? null : $this->dockerCallout($dockyard, $operations),
            'overviewKey' => $this->overviewKey($project),
            'renamedDomain' => $this->renaming ? $this->renamedDomain($dockyard) : null,
            'poll' => $this->pollInterval($operation->running ? '1500ms' : '6s'),
            'logLines' => ContainerLogs::LINES,
        ])->title($project->name);
    }

    /**
     * The badge that says whether the site answers, from the check the
     * supervisor published; null while no container runs, since the
     * supervisor checks only running projects (without Docker the state is
     * unknown, so the Docker callout is all the page says), and while the
     * user keeps the web service stopped: that its site does not answer is
     * not a failure.
     */
    private function siteBadge(Dockyard $dockyard, Project $project, ContainerStatus $status, LocalTime $localTime): ?SiteBadge
    {
        if (! in_array($status->state, [RunState::Running, RunState::Partial], true)
            || in_array($project->webService?->name, $status->stoppedByUser, true)) {
            return null;
        }

        $check = $dockyard->siteCheck($project);

        return SiteBadge::of($check, $dockyard->siteCheckInterval($check), $localTime);
    }

    /**
     * The key of the General tab: it changes with what its form edits, so a
     * name, service or port changed elsewhere (or by the form's own save)
     * mounts the tab again with the stored values.
     */
    private function overviewKey(Project $project): string
    {
        $form = [$project->name, $project->webService?->name, $project->webService?->port];

        return "project-overview-{$project->slug}-".hash('xxh128', (string) json_encode($form));
    }

    /**
     * The domain the name in the rename dialog would give the project, or
     * null while it has nothing to make one from.
     */
    private function renamedDomain(Dockyard $dockyard): ?string
    {
        try {
            return $dockyard->domainForName($this->newName);
        } catch (DockyardException) {
            return null;
        }
    }

    private function project(): Project
    {
        return $this->project ??= app(Dockyard::class)->projectOrFail($this->slug);
    }
}
