<?php

namespace App\Dockyard\Environment;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Hardware;
use App\Dockyard\Host\Homebrew;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Runtime\MachineState;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\ProgressWriter;
use InvalidArgumentException;

/**
 * Installs what this Mac lacks for the chosen mode: Homebrew first when it
 * is missing, then the formulae the checks name, from the fixed list of
 * EnvironmentChecks, then those older than Dockyard needs
 * (EnvironmentChecks::MINIMUM_VERSIONS), and in managed mode, last, the
 * Dockyard machine with the resources the user chose. Only the app runs
 * it, as the internal `dockyard:setup` command.
 *
 * Running it again is safe: the plan is made from what is missing at that
 * moment, so what a run left installed is not installed twice.
 */
class DependencyInstaller
{
    public function __construct(
        private readonly EnvironmentChecks $checks,
        private readonly Homebrew $homebrew,
        private readonly Runtimes $runtimes,
        private readonly Hardware $hardware,
    ) {}

    /**
     * What installing for $mode would do now, in order. In managed mode the
     * machine is created with $resources (the proposal for this Mac unless
     * given), or started when it exists and is stopped. When Colima is
     * installed with Homebrew and does not say how the machine is, there is
     * no machine step: it may exist, and creating it could end up deleting
     * it. $tunnels, the programs the user wants for sharing projects, go
     * last: they are optional, so one that fails leaves the rest done.
     *
     * @param  list<string>  $tunnels
     * @return list<InstallStep>
     */
    public function plan(RuntimeMode $mode, ?Resources $resources = null, array $tunnels = []): array
    {
        $steps = [];

        if (! $this->homebrew->isInstalled()) {
            $steps[] = InstallStep::installHomebrew();
        }

        $formulae = $this->formulaeToFix($mode, CheckFix::InstallFormulae);

        if ($formulae !== []) {
            $steps[] = InstallStep::installFormulae($formulae);
        }

        $outdated = $this->formulaeToFix($mode, CheckFix::UpgradeFormulae);

        if ($outdated !== []) {
            $steps[] = InstallStep::upgradeFormulae($outdated);
        }

        if ($mode === RuntimeMode::Managed) {
            $state = $this->runtimes->managed()->status()->state;

            $steps = match ($state) {
                MachineState::Running => $steps,
                MachineState::Stopped => [...$steps, InstallStep::startMachine()],
                MachineState::Unknown => $this->homebrew->has('colima')
                    ? $steps
                    : [...$steps, InstallStep::createMachine($resources ?? Resources::proposed($this->hardware))],
                MachineState::Missing => [...$steps, InstallStep::createMachine($resources ?? Resources::proposed($this->hardware))],
            };
        }

        return $tunnels === [] ? $steps : [...$steps, InstallStep::installFormulae($tunnels)];
    }

    /**
     * Carry out $steps in order, writing what each does and what its tools
     * print. The first one that fails stops the rest. $step hears
     * «Step 2 of 3: …» as each one begins.
     *
     * @param  list<InstallStep>  $steps
     * @param  (callable(Message): void)|null  $step
     *
     * @throws DockyardException when a step fails, or the resources of the machine do not fit this Mac (then nothing runs)
     */
    #[Slow]
    public function run(array $steps, ?callable $step = null, ?callable $output = null): void
    {
        foreach ($steps as $installStep) {
            if ($installStep->resources !== null) {
                $installStep->resources->assertFits($this->hardware);
            }
        }

        $progress = ProgressWriter::to($output);

        foreach ($steps as $index => $installStep) {
            if ($step !== null) {
                $step(new Message('Step :current of :total: :step', [
                    'current' => $index + 1,
                    'total' => count($steps),
                    'step' => $installStep->description(),
                ]));
            }

            $progress->line('→ '.$installStep->description()->english());

            match ($installStep->action) {
                CheckFix::InstallHomebrew => $this->homebrew->installHomebrew($output),
                CheckFix::InstallFormulae => $this->homebrew->install($installStep->formulae, $output),
                CheckFix::UpgradeFormulae => $this->homebrew->upgrade($installStep->formulae, $output),
                CheckFix::CreateMachine => $this->runtimes->managed()->create($installStep->resources ?? Resources::proposed($this->hardware), $output),
                CheckFix::StartMachine => $this->runtimes->managed()->start($output),
                default => throw new InvalidArgumentException("[{$installStep->action->value}] is not a step of an installation."),
            };
        }
    }

    /**
     * The formulae the checks of $mode fix with $fix: those missing, or
     * those older than Dockyard needs. The checks are the machine's tools in
     * managed mode, and mkcert in both.
     *
     * @return list<string>
     */
    private function formulaeToFix(RuntimeMode $mode, CheckFix $fix): array
    {
        $ids = $mode === RuntimeMode::Managed ? [CheckId::Tools, CheckId::Mkcert] : [CheckId::Mkcert];
        $formulae = [];

        foreach ($ids as $id) {
            $check = $this->checks->check($id, $mode);

            if ($check->fix === $fix) {
                $formulae = [...$formulae, ...$check->formulae];
            }
        }

        return $formulae;
    }

    /**
     * The formulae Dockyard installed, the only ones it updates.
     *
     * @return list<string>
     */
    public function updatable(): array
    {
        return $this->homebrew->installedByDockyard();
    }

    /**
     * Update with Homebrew the formulae Dockyard installed.
     *
     * @throws DockyardException when it installed none, or Homebrew fails
     */
    #[Slow]
    public function update(?callable $output = null): void
    {
        $formulae = $this->updatable();

        if ($formulae === []) {
            throw new DockyardException('Dockyard did not install any tool with Homebrew: there is nothing of its own to update.');
        }

        $this->homebrew->upgrade($formulae, $output);
    }
}
