<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Launch;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Runtime\MachineStatus;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Support\Message;
use Illuminate\Contracts\Process\InvokedProcess;

/**
 * Dockyard's API for the container runtime: whose Docker it uses and the
 * Dockyard machine of the managed mode. Only the app manages the machine,
 * through the internal `dockyard:runtime` command. Only Dockyard uses it:
 * it calls Dockyard's collaborators.
 */
trait ManagesRuntime
{
    public function runtimeMode(): RuntimeMode
    {
        return $this->settings->runtimeMode();
    }

    /**
     * What Colima says about the Dockyard machine. It asks Colima: never
     * while a page renders.
     */
    public function machineStatus(): MachineStatus
    {
        return $this->runtimes->managed()->status();
    }

    /**
     * The resources the Dockyard machine was created with, or null.
     */
    public function machineResources(): ?Resources
    {
        return $this->settings->machineResources();
    }

    /**
     * The folders the Docker in use shares with its containers, or null when
     * it does not say.
     *
     * @return list<string>|null
     */
    public function sharedFolders(): ?array
    {
        return $this->runtimes->current()->sharedFolders();
    }

    /**
     * Whether the user stopped the Dockyard machine from Dockyard.
     */
    public function isMachineStoppedOnPurpose(): bool
    {
        return $this->runtimes->managed()->isStoppedOnPurpose();
    }

    /**
     * What the Dockyard machine gets on this Mac unless chosen otherwise.
     */
    public function proposedResources(): Resources
    {
        return Resources::proposed($this->hardware);
    }

    /**
     * Create the Dockyard machine, start it and use it from then on. Nothing
     * is saved when it fails.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function createMachine(?Resources $resources = null, ?callable $output = null): void
    {
        $this->runtimes->managed()->create($resources ?? $this->proposedResources(), $output);
    }

    /**
     * Start the Dockyard machine with its saved values.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function startMachine(?callable $output = null): void
    {
        $this->runtimes->managed()->start($output);
    }

    /**
     * Stop the projects, the add-ons and the router, and then the Dockyard
     * machine, leaving the mark that it was on purpose.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function stopMachine(?callable $output = null): void
    {
        $this->assertMachineInUse();
        $this->runtimeChanges->stopMachine($output);
    }

    /**
     * stopMachine() and then startMachine().
     *
     * @throws DockyardException
     */
    #[Slow]
    public function restartMachine(?callable $output = null): void
    {
        $this->stopMachine($output);
        $this->startMachine($output);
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
        $this->runtimeChanges->deleteMachine($output);
    }

    /**
     * Restart the Dockyard machine with $resources and sharing $mounts
     * (null: what it shares now): what runs on it stops first and starts
     * again after, also when the new values do not work and it goes back
     * to the previous ones. A folder it cannot share is refused before
     * anything stops.
     *
     * @param  list<string>|null  $mounts
     *
     * @throws DockyardException
     */
    #[Slow]
    public function configureMachine(Resources $resources, ?array $mounts, ?callable $output = null): void
    {
        $this->assertMachineInUse();
        $this->runtimeChanges->configureMachine($resources, $mounts, $output);
    }

    /**
     * Use $mode from now on: everything running on the Docker left is
     * stopped first, and leaving the Dockyard machine stops it too. The
     * mode is saved only once that worked. The Dockyard machine has to
     * exist: the setup assistant creates it.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function useRuntimeMode(RuntimeMode $mode, ?callable $output = null): void
    {
        $this->runtimeChanges->useMode($mode, $output);
    }

    /**
     * The folders the Dockyard machine always shares.
     *
     * @return list<string>
     */
    public function fixedSharedFolders(): array
    {
        return $this->runtimes->managed()->fixedFolders();
    }

    /**
     * Whether opening Dockyard has anything to start (see Launch).
     */
    public function needsLaunch(): bool
    {
        return $this->launch->isNeeded();
    }

    /**
     * The step a launch starts in, written when it is dispatched (see
     * Launch::firstStep()).
     */
    public function launchFirstStep(): Message
    {
        return Launch::firstStep();
    }

    /**
     * Start what Dockyard starts when it opens: Docker, the router and the
     * marked add-ons and projects (see Launch). $step hears each step of
     * getting Docker ready, and null once it answers.
     *
     * @param  callable(?Message): void  $step
     *
     * @throws DockyardException when Docker could not be woken or did not answer, or something marked did not start
     */
    #[Slow]
    public function launch(callable $step, ?callable $output = null): void
    {
        $this->launch->run(step: $step, output: $output);
    }

    /**
     * Whether Docker not answering now is a drop of the Dockyard machine to
     * recover from (MachineRecovery::isDrop()).
     */
    public function machineDropped(): bool
    {
        return $this->machineRecovery->isDrop();
    }

    /**
     * Start the Dockyard machine again in the background, and then what was
     * running before it stopped. Returns whether it was launched.
     */
    public function recoverMachineInBackground(): bool
    {
        return $this->machineRecovery->dispatch();
    }

    /**
     * Start the Dockyard machine after a drop, and then the router and what
     * was running the last time Docker answered.
     *
     * @throws DockyardException
     */
    #[Slow]
    public function recoverMachine(?callable $output = null): void
    {
        $this->assertMachineInUse();
        $this->machineRecovery->recover($output);
    }

    /**
     * Start deleting, in the Dockyard machine, the build cache nothing has
     * used for a week, without waiting for it. Null with the user's Docker:
     * there the cache is also the one of the user's own builds.
     *
     * @throws DockyardException when there is no docker CLI
     */
    public function startCleaningBuildCache(): ?InvokedProcess
    {
        return $this->settings->runtimeMode() === RuntimeMode::Managed ? $this->docker->startPruningBuildCache(days: 7) : null;
    }

    /**
     * @throws DockyardException when Dockyard uses the user's Docker
     */
    private function assertMachineInUse(): void
    {
        if ($this->settings->runtimeMode() !== RuntimeMode::Managed) {
            throw new DockyardException('Dockyard uses your own Docker: there is no Dockyard machine.');
        }
    }
}
