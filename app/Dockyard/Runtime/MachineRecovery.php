<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Docker\SharedDockerStatus;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\OperationRequest;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Router\Router;
use App\Dockyard\Settings;
use App\Models\Addon;
use App\Models\Project;

/**
 * Brings the Dockyard machine back when Docker stops answering while the
 * app is open, without Dockyard having asked
 * (docs/diseno/patrones.md#si-la-máquina-se-detiene): starts the machine,
 * then the router and what was running the last time Docker answered,
 * each as its own operation. The supervisor asks once per drop; after
 * that, the user.
 */
class MachineRecovery
{
    /** At most this long for each thing it starts again. */
    private const OPERATION_WAIT_SECONDS = 1800;

    public function __construct(
        private readonly Runtimes $runtimes,
        private readonly Operations $operations,
        private readonly SharedDockerStatus $dockerStatus,
        private readonly Router $router,
        private readonly Settings $settings,
    ) {}

    /**
     * Whether a Docker that stopped answering is a drop to recover from:
     * the Dockyard machine is in use, it was not stopped on purpose, and no
     * operation that stops or starts it on its own runs (the machine's
     * own, a quit or teardown, the launch or an installation).
     */
    public function isDrop(): bool
    {
        if ($this->settings->runtimeMode() !== RuntimeMode::Managed || $this->runtimes->managed()->isStoppedOnPurpose()) {
            return false;
        }

        foreach ([OperationKey::runtime(), OperationKey::teardown(), OperationKey::launch(), OperationKey::setup()] as $key) {
            if ($this->operations->running($key)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ask for the recovery in the background, as the `runtime` operation.
     * Returns whether it was launched.
     */
    public function dispatch(): bool
    {
        return $this->operations->dispatch(OperationKey::runtime(), OperationLabel::RecoveringMachine, ['dockyard:runtime', 'recover'], notify: true);
    }

    /**
     * Start the machine, and then what was running.
     *
     * @throws DockyardException when the machine does not start, or something that was running does not
     */
    #[Slow]
    public function recover(?callable $output = null): void
    {
        $this->runtimes->managed()->start($output);
        $this->startAgain($this->dockerStatus->lastRunning());
    }

    /**
     * Start again, each as its own operation, the router and the add-ons
     * and projects among $composeProjects: the Compose projects that were
     * running.
     *
     * @param  list<string>  $composeProjects
     *
     * @throws DockyardException when one of them does not start
     */
    #[Slow]
    public function startAgain(array $composeProjects): void
    {
        $this->operations->startInOrder([
            fn () => in_array($this->router->composeProjectName(), $composeProjects, true) ? [OperationRequest::router()] : [],
            fn () => Addon::query()->orderBy('name')->get()
                ->filter(fn (Addon $addon) => in_array($addon->composeProjectName(), $composeProjects, true))
                ->map(fn (Addon $addon) => OperationRequest::addon($addon))->values()->all(),
            fn () => Project::query()->orderByRaw('lower(name)')->get()
                ->filter(fn (Project $project) => in_array($project->composeProjectName(), $composeProjects, true))
                ->map(fn (Project $project) => OperationRequest::project($project))->values()->all(),
        ], self::OPERATION_WAIT_SECONDS);
    }
}
