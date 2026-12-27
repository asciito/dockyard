<?php

namespace App\Livewire\MenuBar;

use App\Desktop\ConfirmDialog;
use App\Desktop\MainWindow;
use App\Desktop\Quit;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\RunState;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Models\Addon;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Native\Desktop\Facades\MenuBar;

/**
 * Compact panel shown from the menu bar icon: router, projects and add-ons
 * with one-click start/stop, plus shortcuts to the main window and quitting.
 *
 * @phpstan-type Toggle array{icon: string, label: string}
 * @phpstan-type ProjectRow array{slug: string, name: string, state: RunState|string, meta: ?string, busy: bool, toggle: ?Toggle, url: string}
 * @phpstan-type AddonRow array{key: string, name: string, state: RunState|string, meta: string, busy: bool, toggle: ?Toggle, console: bool}
 */
#[Layout('layouts.menubar')]
#[Title('Dockyard')]
class Panel extends Component
{
    use InteractsWithDesktop;

    public const WIDTH = 300;

    public function toggleRouter(Dockyard $dockyard): void
    {
        $dockyard->isRouterRunningNow()
            ? $this->controlRouter(OperationLabel::StoppingRouter)
            : $this->controlRouter(OperationLabel::StartingRouter);
    }

    public function toggleProject(string $slug, Dockyard $dockyard): void
    {
        $project = $dockyard->project($slug);

        if ($project === null) {
            return;
        }

        $dockyard->status($project)->state->isStopped()
            ? $this->controlProject($slug, OperationLabel::Starting)
            : $this->controlProject($slug, OperationLabel::Stopping);
    }

    public function toggleAddon(string $key, Dockyard $dockyard): void
    {
        $addon = $dockyard->addon($key);

        if ($addon === null) {
            return;
        }

        $dockyard->addonStatus($addon)->state->isStopped()
            ? $this->controlAddon($key, OperationLabel::Starting)
            : $this->controlAddon($key, OperationLabel::Stopping);
    }

    /**
     * Stop everything, once the system's dialog confirms it: the panel is a
     * menu and holds no modal.
     */
    public function teardown(ConfirmDialog $dialog, Dockyard $dockyard): void
    {
        $confirmation = $dockyard->teardownConfirmation();

        if (! $dialog->confirm($confirmation['question']->localized(), $confirmation['description']->localized(), __('Stop all'))) {
            return;
        }

        $this->operate(OperationKey::teardown(), OperationLabel::StoppingEverything, ['dockyard:teardown']);
    }

    /**
     * Open (or focus) the main window on one of its pages.
     */
    public function openApp(MainWindow $window, string $route = 'projects.index'): void
    {
        $this->show($window, route(in_array($route, ['projects.index', 'addons.index', 'settings'], true) ? $route : 'projects.index'));
    }

    public function openProject(string $slug, Dockyard $dockyard, MainWindow $window): void
    {
        if ($dockyard->project($slug) !== null) {
            $this->show($window, route('projects.show', $slug));
        }
    }

    public function openAddon(string $key, Dockyard $dockyard, MainWindow $window): void
    {
        if ($dockyard->addon($key) !== null) {
            $this->show($window, route('addons.index', ['addon' => $key]));
        }
    }

    private function show(MainWindow $window, string $url): void
    {
        if (! $this->runningInNativeApp()) {
            $this->redirect($url);

            return;
        }

        $window->open($url);
        MenuBar::hide();
    }

    /**
     * Resize the menu bar window to the panel's height.
     */
    public function fit(int $height): void
    {
        if ($this->runningInNativeApp()) {
            MenuBar::resize(self::WIDTH, max(120, min($height, 640)));
        }

        $this->skipRender();
    }

    /**
     * Stop everything, then quit (see Quit); the panel shows the progress.
     */
    public function quit(Quit $quit): void
    {
        if ($this->runningInNativeApp()) {
            $quit->request();
        }
    }

    public function render(Dockyard $dockyard, Operations $operations, Quit $quit): View
    {
        $quitting = $quit->pending();
        $teardown = $operations->state(OperationKey::teardown());
        $quitRow = $this->quitRow($dockyard->teardownOnQuit(), $quitting);

        // While the registry cannot be read there is nothing to list: the
        // panel leads to the recovery screen and can still quit.
        if ($dockyard->registryProblem() !== null) {
            return view('livewire.menu-bar.panel', [
                'unreadable' => true,
                'summary' => $quitting ? __('Quitting…') : __('The database cannot be read'),
                'quit' => $quitRow,
                'poll' => $this->pollInterval($teardown->running || $quitting ? '2s' : '10s'),
            ]);
        }

        $docker = $dockyard->isDockerAvailable();
        $canAct = $docker && ! $quitting;
        $routerRunning = $docker && $dockyard->isRouterRunning();
        $router = $operations->state(OperationKey::router());
        $launchStep = $operations->state(OperationKey::launch())->step;

        $projects = $dockyard->projects()->map(fn (Project $project) => $this->projectRow($dockyard, $operations, $project, $canAct));
        $addons = $dockyard->addons()->map(fn (Addon $addon) => $this->addonRow($dockyard, $operations, $addon, $canAct));

        $busy = $router->running || $launchStep !== null || $projects->contains('busy', true) || $addons->contains('busy', true);

        return view('livewire.menu-bar.panel', [
            'unreadable' => false,
            'summary' => match (true) {
                $quitting => __('Quitting…'),
                ! $docker && $launchStep !== null => $launchStep->localized(),
                ! $docker => __('Docker is not responding'),
                $router->running => __(':operation…', ['operation' => $router->labelText(__('Router'))]),
                $routerRunning => __('Router running'),
                default => __('Router stopped'),
            },
            'projects' => $projects,
            'addons' => $addons,
            'canAct' => $canAct,
            'router' => [
                'label' => $routerRunning ? __('Stop the router') : __('Start the router'),
                'disabled' => $router->running,
            ],
            'teardown' => [
                'label' => $teardown->running ? __('Stopping all…') : __('Stop all'),
                'disabled' => $teardown->running,
            ],
            'quit' => $quitRow,
            'poll' => $this->pollInterval($busy || $teardown->running || $quitting ? '2s' : '10s'),
        ]);
    }

    /**
     * The row of a project: its state, with the services that keep restarting
     * and the ones the user stopped by hand, or the operation that works on it, and the button that starts or
     * stops it when it can.
     *
     * @return ProjectRow
     */
    private function projectRow(Dockyard $dockyard, Operations $operations, Project $project, bool $canAct): array
    {
        $status = $dockyard->status($project);
        $state = $status->state;
        $operation = $operations->state(OperationKey::project($project->slug));

        return [
            'slug' => $project->slug,
            'name' => $project->name,
            'state' => $operation->running ? 'busy' : $state,
            'meta' => $operation->running ? __(':operation…', ['operation' => $operation->labelText()]) : $status->note(),
            'busy' => $operation->running,
            'toggle' => $canAct && ! $operation->running ? $this->toggleButton($state, $project->name) : null,
            'url' => $dockyard->url($project),
        ];
    }

    /**
     * The row of an add-on: like a project's, with its type and port while
     * nothing works on it, or that it keeps restarting, and its web console
     * while it runs.
     *
     * @return AddonRow
     */
    private function addonRow(Dockyard $dockyard, Operations $operations, Addon $addon, bool $canAct): array
    {
        $status = $dockyard->addonStatus($addon);
        $state = $status->state;
        $operation = $operations->state(OperationKey::addon($addon->key));

        return [
            'key' => $addon->key,
            'name' => $addon->name,
            'state' => $operation->running ? 'busy' : $state,
            'meta' => $operation->running ? __(':operation…', ['operation' => $operation->labelText()]) : $status->addonNote() ?? $addon->type->label().' :'.$addon->mainPort(),
            'busy' => $operation->running,
            'toggle' => $canAct && ! $operation->running ? $this->toggleButton($state, $addon->name) : null,
            'console' => $dockyard->addonWebUrl($addon) !== null && $state->isRunning(),
        ];
    }

    /**
     * @return Toggle
     */
    private function toggleButton(RunState $state, string $name): array
    {
        return $state->isStopped()
            ? ['icon' => 'play', 'label' => __('Start :name', ['name' => $name])]
            : ['icon' => 'stop', 'label' => __('Stop :name', ['name' => $name])];
    }

    /**
     * "Quit", which warns that it stops everything when the preference says so.
     *
     * @return array{label: string, meta: ?string, disabled: bool}
     */
    private function quitRow(bool $teardownOnQuit, bool $quitting): array
    {
        return [
            'label' => $quitting ? __('Stopping all and quitting…') : __('Quit'),
            'meta' => $teardownOnQuit && ! $quitting ? __('stops all') : null,
            'disabled' => $quitting,
        ];
    }
}
