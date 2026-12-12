<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Environment\DependencyInstaller;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Projects\ProjectRunner;
use App\Dockyard\Settings;
use App\Dockyard\Support\ProgressWriter;

/**
 * Changes to the container runtime that stop what runs on it first: the
 * mode in use, stopping or deleting the Dockyard machine, its values, and
 * updating the tools when the machine has to restart for it. After a new
 * set of values or an update, what was running starts again
 * (MachineRecovery::startAgain()).
 */
class RuntimeChanges
{
    public function __construct(
        private readonly Runtimes $runtimes,
        private readonly Settings $settings,
        private readonly Docker $docker,
        private readonly ProjectRunner $runner,
        private readonly MachineRecovery $machineRecovery,
        private readonly DependencyInstaller $installer,
    ) {}

    /**
     * Use $mode from now on: everything running on the Docker left is
     * stopped first, and leaving the Dockyard machine stops it too. The
     * mode is saved only once that worked. The Dockyard machine has to
     * exist: the setup assistant creates it.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function useMode(RuntimeMode $mode, ?callable $output = null): void
    {
        $current = $this->settings->runtimeMode();

        if ($mode === $current) {
            return;
        }

        $managed = $this->runtimes->managed();

        if ($mode === RuntimeMode::Managed && ($this->settings->machineResources() === null || ! $managed->status()->exists())) {
            throw new DockyardException('The Dockyard machine has not been created. The setup assistant creates it.');
        }

        $this->runner->teardown($output);

        if ($current === RuntimeMode::Managed && $managed->status()->state === MachineState::Running) {
            $managed->stop($output);
        }

        if ($mode === RuntimeMode::Managed) {
            $managed->start($output);
        }

        $this->settings->useRuntime($mode);
        $this->docker->forgetCache();
    }

    /**
     * Stop the projects, the add-ons and the router, and then the Dockyard
     * machine, leaving the mark that it was on purpose. The facade checks
     * first that the machine is in use.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function stopMachine(?callable $output = null): void
    {
        $this->runner->teardown($output);

        ProgressWriter::to($output)->line('Stopping the Dockyard machine…');
        $this->runtimes->managed()->stop($output);
    }

    /**
     * Delete the Dockyard machine, with its containers, images and volumes,
     * and go back to the user's Docker.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function deleteMachine(?callable $output = null): void
    {
        if ($this->settings->machineResources() === null && ! $this->runtimes->managed()->status()->exists()) {
            throw new DockyardException('There is no Dockyard machine.');
        }

        if ($this->settings->runtimeMode() === RuntimeMode::Managed) {
            $this->runner->teardown($output);
        }

        $this->runtimes->managed()->delete($output);
    }

    /**
     * Restart the Dockyard machine with $resources and sharing $mounts
     * (null: what it shares now): what runs on it stops first and starts
     * again after, also when the new values do not work and it goes back
     * to the previous ones. A folder it cannot share is refused before
     * anything stops. The facade checks first that the machine is in use.
     *
     * @param  list<string>|null  $mounts
     *
     * @throws DockyardException
     */
    #[Slow]
    public function configureMachine(Resources $resources, ?array $mounts, ?callable $output = null): void
    {
        $this->runtimes->managed()->assertShareable($mounts ?? []);
        $running = $this->runningComposeProjects();
        $this->runner->teardown($output);

        try {
            $this->runtimes->managed()->reconfigure($resources, $mounts, $output);
        } finally {
            if ($this->docker->available()) {
                $this->machineRecovery->startAgain($running);
            }
        }
    }

    /**
     * Update with Homebrew the formulae Dockyard installed. When Colima is
     * among them and the Dockyard machine runs, the machine is stopped
     * first, with what runs on it, and all of it started again after, also
     * when the update fails: the machine keeps running the old Colima until
     * it restarts.
     *
     * @throws DockyardException when Homebrew fails, or what was running does not start again
     */
    #[Slow]
    public function updateTools(?callable $output = null): void
    {
        $managed = $this->runtimes->managed();
        $restartsMachine = $this->settings->runtimeMode() === RuntimeMode::Managed
            && in_array('colima', $this->installer->updatable(), true)
            && $managed->status()->state === MachineState::Running;

        if (! $restartsMachine) {
            $this->installer->update($output);

            return;
        }

        $running = $this->runningComposeProjects();
        $this->runner->teardown($output);
        $managed->stop($output);

        try {
            $this->installer->update($output);
        } finally {
            $managed->start($output);
            $this->docker->forgetCache();

            if ($this->docker->available()) {
                $this->machineRecovery->startAgain($running);
            }
        }
    }

    /**
     * The Compose projects with a running container now.
     *
     * @return list<string>
     */
    private function runningComposeProjects(): array
    {
        if (! $this->docker->available()) {
            return [];
        }

        return $this->docker->runningComposeProjects();
    }
}
