<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Environment\Check;
use App\Dockyard\Environment\CheckId;
use App\Dockyard\Environment\InstallStep;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Support\Message;
use App\Models\Project;

/**
 * Dockyard's API for what this Mac needs: the environment checks and the
 * installer of what is missing. The checks ask the system (docker,
 * colima, lsof, security), so they never run while a page renders. Only
 * Dockyard uses it: it calls Dockyard's collaborators.
 */
trait ManagesEnvironment
{
    /**
     * Every environment check, for $mode (the one in use unless given).
     *
     * @return list<Check>
     */
    public function environmentChecks(?RuntimeMode $mode = null): array
    {
        return $this->checks->all($mode);
    }

    public function environmentCheck(CheckId $id, ?RuntimeMode $mode = null): Check
    {
        return $this->checks->check($id, $mode);
    }

    /**
     * The stubs in the Dockyard home the user edited, by path: they differ
     * from the ones this version ships, and Dockyard does not update them.
     *
     * @return list<string>
     */
    public function editedStubs(): array
    {
        return $this->stubs->edited();
    }

    /**
     * The projects with services that run Node as root in their folder,
     * where `dockyard npm` and `dockyard composer` write as this Mac's user
     * (ProjectCompose::nodeAsRoot()). None when the registry cannot be read.
     *
     * @return list<array{project: string, services: list<string>}>
     */
    public function projectsWithNodeAsRoot(): array
    {
        $projects = rescue(fn () => Project::allByName()->values()->all(), [], report: false);
        $found = array_map(fn (Project $project) => ['project' => $project->slug, 'services' => $this->projectCompose->nodeAsRoot($project)], $projects);

        return array_values(array_filter($found, fn (array $project) => $project['services'] !== []));
    }

    /**
     * What installing for $mode, and the $tunnels that are missing, would do
     * now, in order (DependencyInstaller::plan()).
     *
     * @param  list<ShareProvider>  $tunnels
     * @return list<InstallStep>
     */
    public function installPlan(RuntimeMode $mode, ?Resources $resources = null, array $tunnels = []): array
    {
        return $this->installer->plan($mode, $resources, $this->sharing->missingPrograms($tunnels));
    }

    /**
     * Install what $mode lacks, and in managed mode create or start the
     * machine with $resources; $tunnels go last. $step hears «Step 2 of 3: …» as each step
     * begins.
     *
     * @param  (callable(Message): void)|null  $step
     * @param  list<ShareProvider>  $tunnels
     *
     * @throws DockyardException when a step fails
     */
    #[Slow]
    public function installForMode(RuntimeMode $mode, ?Resources $resources = null, ?callable $step = null, ?callable $output = null, array $tunnels = []): void
    {
        $this->installer->run($this->installPlan($mode, $resources, $tunnels), step: $step, output: $output);
    }

    /**
     * The Homebrew formulae Dockyard installed, the ones «Actualizar
     * herramientas…» updates.
     *
     * @return list<string>
     */
    public function toolsToUpdate(): array
    {
        return $this->installer->updatable();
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
        $this->runtimeChanges->updateTools($output);
    }

    /**
     * Whether the main window shows the setup assistant instead of its
     * sections: it was never completed, or the last launch found a mandatory
     * check failing (Onboarding).
     */
    public function onboardingNeeded(): bool
    {
        return $this->onboarding->isNeeded();
    }

    public function onboardingCompleted(): bool
    {
        return $this->onboarding->isCompleted();
    }

    /**
     * The mandatory check the last launch found failing, or null.
     */
    public function pendingCheck(): ?CheckId
    {
        return $this->onboarding->pendingCheck();
    }

    /**
     * Remember that the setup assistant was completed: it no longer opens on
     * its own.
     */
    public function completeOnboarding(): void
    {
        $this->onboarding->complete();
    }

    /**
     * Forget a failing check the launch left once the assistant saw it pass.
     */
    public function clearPendingCheck(): void
    {
        $this->onboarding->clearPending();
    }

    /**
     * What the user's Docker is like, for choosing the mode: whether there is
     * a docker CLI, whether it answers, whether it has Compose and Buildx,
     * and the CPUs and memory (GB) it gives its containers when it answers.
     * It asks docker: never while a page renders.
     *
     * @return array{installed: bool, answers: bool, usable: bool, cpus: int|null, memory: int|null}
     */
    public function userDocker(): array
    {
        $external = $this->runtimes->external();
        $installed = $this->docker->isInstalled();
        $capacity = $installed ? $external->capacity() : null;

        return [
            'installed' => $installed,
            'answers' => $capacity !== null,
            'usable' => $capacity !== null && $external->isUsable(),
            'cpus' => $capacity['cpus'] ?? null,
            'memory' => $capacity['memory'] ?? null,
        ];
    }

    /**
     * Why this Mac cannot have the Dockyard machine, or null when it can.
     */
    public function machineDoesNotFit(): ?Message
    {
        try {
            Resources::assertEnough($this->hardware);
        } catch (DockyardException $e) {
            return $e->reason;
        }

        return null;
    }

    /**
     * The most this Mac can give the Dockyard machine (Resources::limits()).
     */
    public function resourceLimits(): Resources
    {
        return Resources::limits($this->hardware);
    }

    /**
     * The least the Dockyard machine can have; the disk of a machine that
     * exists ($currentDisk) never shrinks (Resources::minimums()).
     */
    public function resourceMinimums(?int $currentDisk = null): Resources
    {
        return Resources::minimums($currentDisk);
    }

    /**
     * What is wrong with each of $resources on this Mac, by field; for a
     * machine that exists, its disk ($currentDisk) only grows
     * (Resources::problems()).
     *
     * @return array<'cpus'|'memory'|'disk', Message>
     */
    public function resourceProblems(Resources $resources, ?int $currentDisk = null): array
    {
        return $resources->problems($this->hardware, $currentDisk);
    }

    /**
     * The memory of this Mac, in GB: the machine is warned against taking
     * more than half of it.
     */
    public function macMemory(): int
    {
        return $this->hardware->memory();
    }
}
