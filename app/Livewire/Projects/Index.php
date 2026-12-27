<?php

namespace App\Livewire\Projects;

use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Operations\OperationType;
use App\Dockyard\Support\RunState;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\ShowsDockerCallout;
use App\Livewire\Concerns\ShowsPendingAdds;
use App\Models\Project;
use App\View\InlineCode;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Projects: a card per registered project and per project being added,
 * with a search, a filter by state and a selection to start, restart or
 * stop several at once. Adding one (Projects\Create) is a component of its
 * own.
 *
 * @phpstan-type ProjectCard array{project: Project, stack: DetectedStack, state: RunState, running: int, total: int, note: ?string, url: string, secured: bool, missing: bool, thumbnail: ?string, path: string, busy: bool, working: ?string, notice: ?array{variant: string, message: string}, lifecycle: bool}
 */
class Index extends Component
{
    use InteractsWithDesktop;
    use ShowsDockerCallout;
    use ShowsPendingAdds;

    /**
     * Sent by the add dialog when it starts registering a project, for its
     * provisional card to show at once.
     */
    public const CHANGED = 'project-changed';

    /** The states the list can be filtered by. */
    private const FILTERS = ['all', 'running', 'stopped'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $filter = 'all';

    /**
     * The slugs of the selected projects, for the bulk actions
     * (patrones.md#acciones-en-grupo). Only those on screen stay selected.
     *
     * @var list<string>
     */
    public array $selected = [];

    /**
     * The add dialog started registering a project: show its card.
     */
    #[On(self::CHANGED)]
    public function showChange(): void {}

    public function mount(): void
    {
        $this->updatedFilter();
    }

    /**
     * A project may have left the screen since the last request (it
     * stopped, it went away, Docker stopped answering): it stops being
     * selected.
     */
    public function hydrate(Dockyard $dockyard): void
    {
        $this->keepSelectionOnScreen($dockyard);
    }

    /**
     * The search, the filter or the selection changed: only the projects
     * on screen stay selected.
     */
    public function updated(Dockyard $dockyard): void
    {
        $this->keepSelectionOnScreen($dockyard);
    }

    /**
     * An unknown filter, from the address or the browser, shows every project.
     */
    public function updatedFilter(): void
    {
        $this->filter = in_array($this->filter, self::FILTERS, true) ? $this->filter : 'all';
    }

    public function start(string $slug, Dockyard $dockyard): void
    {
        if ($dockyard->isRegistered($slug)) {
            $this->controlProject($slug, OperationLabel::Starting);
        }
    }

    public function stop(string $slug, Dockyard $dockyard): void
    {
        if ($dockyard->isRegistered($slug)) {
            $this->controlProject($slug, OperationLabel::Stopping);
        }
    }

    public function restart(string $slug, Dockyard $dockyard): void
    {
        if ($dockyard->isRegistered($slug)) {
            $this->controlProject($slug, OperationLabel::Restarting);
        }
    }

    /**
     * Start the selected projects that are stopped.
     */
    public function startSelected(Dockyard $dockyard): void
    {
        $this->operateOnSelected($dockyard, OperationLabel::Starting, stopped: true);
    }

    /**
     * Restart the selected projects that are not stopped.
     */
    public function restartSelected(Dockyard $dockyard): void
    {
        $this->operateOnSelected($dockyard, OperationLabel::Restarting, stopped: false);
    }

    /**
     * Stop the selected projects that are not stopped.
     */
    public function stopSelected(Dockyard $dockyard): void
    {
        $this->operateOnSelected($dockyard, OperationLabel::Stopping, stopped: false);
    }

    public function render(Dockyard $dockyard, Operations $operations): View
    {
        $docker = $dockyard->isDockerAvailable();
        $cards = $dockyard->projects()->map(fn (Project $project) => $this->card($dockyard, $operations, $project, $docker));

        $counts = [
            'all' => $cards->count(),
            'running' => $cards->filter(fn (array $card) => $card['state']->isRunning())->count(),
            'stopped' => $cards->reject(fn (array $card) => $card['state']->isRunning())->count(),
        ];

        $pending = $this->pending($dockyard, $operations)
            ->map(fn (array $row) => [...$row, 'domain' => $dockyard->localDomain($row['name'])]);
        $busy = $cards->contains('busy', true) || $pending->contains('busy', true);
        $visible = $this->visible($cards);

        return view('livewire.projects.index', [
            'description' => InlineCode::sentence('Docker Compose projects served at :domains through Caddy.', [
                'domains' => '*.localhost',
            ], class: 'font-mono text-code-inline text-ink'),
            'openImport' => Import::OPEN,
            'openCreate' => Create::OPEN,
            'cards' => $visible,
            'selection' => $this->selection($visible, $docker),
            'pending' => $pending,
            'counts' => $counts,
            'dockerAvailable' => $docker,
            'dockerCallout' => $docker ? null : $this->dockerCallout($dockyard, $operations),
            'poll' => $this->listPoll($busy),
        ])->title(__('Projects'));
    }

    /**
     * Launch $label, each as its own operation, for the selected projects
     * that are stopped (or not, with $stopped false), like the buttons of
     * their cards. Those with an operation running are skipped, and one
     * held by a command in the terminal says so. One toast says what
     * started, and the selection empties.
     */
    private function operateOnSelected(Dockyard $dockyard, OperationLabel $label, bool $stopped): void
    {
        if (! $dockyard->isDockerAvailable()) {
            return;
        }

        $names = [];
        $selected = $dockyard->projects()->filter(fn (Project $project) => in_array($project->slug, $this->selected, true));

        foreach ($selected as $project) {
            if ($dockyard->status($project)->state->isStopped() !== $stopped) {
                continue;
            }

            if ($this->controlProject($project->slug, $label, announce: false)) {
                $names[] = $project->name;
            }
        }

        $this->selected = [];

        if ($names !== []) {
            $this->notify(__(':operation :subject…', ['operation' => $label->translated(), 'subject' => implode(', ', $names)]), 'info');
        }
    }

    /**
     * Keep the selection to the projects on screen. Without Docker nothing
     * can be selected. With nothing selected it asks nothing: most polls
     * cost no more than the render.
     */
    private function keepSelectionOnScreen(Dockyard $dockyard): void
    {
        if ($this->selected === []) {
            return;
        }

        $slugs = $dockyard->isDockerAvailable()
            ? $dockyard->projects()
                ->filter(fn (Project $project) => $this->isOnScreen($project, $dockyard->stack($project), $dockyard->status($project)->state))
                ->map(fn (Project $project) => $project->slug)
                ->values()
                ->all()
            : [];

        $this->selected = array_values(array_intersect($this->selected, $slugs));
    }

    /**
     * The selection and what the bulk actions can do with it: $mark is the
     * state of «Select all» (all, some or none), and $toggle the selection
     * it sets when pressed.
     *
     * @param  Collection<array-key, ProjectCard>  $visible
     * @return array{slugs: list<string>, count: int, allSelected: bool, mark: string, toggle: list<string>, canStart: bool, canStop: bool}
     */
    private function selection(Collection $visible, bool $docker): array
    {
        $slugs = $docker ? $visible->map(fn (array $card) => $card['project']->slug)->values()->all() : [];

        $actionable = $visible->filter(fn (array $card) => in_array($card['project']->slug, $this->selected, true) && ! $card['busy']);
        $count = count($this->selected);
        $allSelected = $count === count($slugs);

        return [
            'slugs' => $slugs,
            'count' => $count,
            'allSelected' => $allSelected,
            'mark' => match (true) {
                $allSelected => 'all',
                $count > 0 => 'some',
                default => 'none',
            },
            'toggle' => $allSelected ? [] : $slugs,
            'canStart' => $actionable->contains(fn (array $card) => $card['state']->isStopped()),
            'canStop' => $actionable->contains(fn (array $card) => ! $card['state']->isStopped()),
        ];
    }

    /**
     * What the card of a project shows.
     *
     * @return ProjectCard
     */
    private function card(Dockyard $dockyard, Operations $operations, Project $project, bool $docker): array
    {
        $status = $dockyard->status($project);
        $operation = $operations->state(OperationKey::project($project->slug));
        $thumbnail = $dockyard->thumbnail($project);
        $ended = ! $operation->running;

        return [
            'project' => $project,
            'stack' => $dockyard->stack($project),
            'state' => $status->state,
            'running' => $status->running,
            'total' => $status->total,
            'note' => $status->stoppedByUserNote(),
            'url' => route('projects.show', $project->slug),
            'secured' => $dockyard->isSecured($project),
            'missing' => ! is_dir($project->path),
            'thumbnail' => $thumbnail !== null ? route('thumbnails.show', ['slug' => $project->slug, 'v' => $thumbnail['updated_at']]) : null,
            'path' => PathMask::mask($project->path),
            'busy' => $operation->running,
            'working' => $operation->running ? $operation->labelText() : null,
            'notice' => $ended ? $this->notice($operation) : null,
            'lifecycle' => $docker && $ended,
        ];
    }

    /**
     * Why the last operation of a project failed, or the warning it ended
     * with, for the card.
     *
     * @return array{variant: string, message: string}|null
     */
    private function notice(OperationState $operation): ?array
    {
        return match (true) {
            $operation->failed() => ['variant' => 'danger', 'message' => (string) $operation->failure()],
            $operation->warned() => ['variant' => 'warning', 'message' => (string) $operation->warning()],
            default => null,
        };
    }

    /**
     * The cards that match the search and the filter.
     *
     * @param  Collection<array-key, ProjectCard>  $cards
     * @return Collection<array-key, ProjectCard>
     */
    private function visible(Collection $cards): Collection
    {
        return $cards->filter(fn (array $card): bool => $this->isOnScreen($card['project'], $card['stack'], $card['state']));
    }

    /**
     * Whether $project matches the search and the filter.
     */
    private function isOnScreen(Project $project, DetectedStack $stack, RunState $state): bool
    {
        $search = Str::lower(trim($this->search));
        $haystack = Str::lower("{$project->name} {$project->slug} {$stack->label()} {$project->path}");

        $matchesFilter = match ($this->filter) {
            'running' => $state->isRunning(),
            'stopped' => ! $state->isRunning(),
            default => true,
        };

        return ($search === '' || str_contains($haystack, $search)) && $matchesFilter;
    }

    protected function pendingType(): OperationType
    {
        return OperationType::Project;
    }

    protected function isAdded(Dockyard $dockyard, string $name): bool
    {
        return $dockyard->isRegistered($name);
    }
}
