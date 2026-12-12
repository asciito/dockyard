<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsResourceOptions;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Runtime\RuntimeMode;

/**
 * Internal: the container runtime and the Dockyard machine. `status` (the
 * default) only reads; `create`, `start`, `stop`, `restart`, `recover`,
 * `configure` and `delete` change the machine, and `use` the mode. The app runs it as the `runtime` operation; the
 * `dockyard` script has no order for it, because only the app manages the
 * machine. Every action but `status` holds the machine, so it never runs
 * next to the app's `runtime` operation.
 */
class RuntimeCommand extends DockyardCommand
{
    use ReadsResourceOptions;

    protected $signature = 'dockyard:runtime
        {action=status : status, create, start, stop, restart, recover, configure, use or delete}
        {--cpus= : With create or configure, the CPUs of the machine (default: the proposal, or what it has)}
        {--memory= : With create or configure, its memory in GB}
        {--disk= : With create or configure, its disk in GB}
        {--mount=* : With configure, a folder the machine shares (repeat it; none: the ones it shares now; your home is always shared)}
        {--mode= : With use, the mode to use: external or managed}';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Internal: show the container runtime and manage the Dockyard machine';

    /**
     * The machine is managed whatever happened to the registry: stopping it
     * stops what runs on it the way the teardown does.
     */
    protected function needsRegistry(): bool
    {
        return false;
    }

    public function handle(Dockyard $dockyard): int
    {
        return $this->dispatchAction([
            'status' => ['Container runtime', fn () => $this->showStatus($dockyard)],
            'create' => ['Dockyard machine created', function () use ($dockyard) {
                $this->holdMachine();
                $resources = $this->resourceOptions($dockyard->proposedResources());
                $this->streaming('Creating the Dockyard machine', fn (callable $output) => $dockyard->createMachine($resources, $output));
                $this->components->info('The Dockyard machine is running, and Dockyard uses it from now on.');
            }],
            'start' => ['Dockyard machine started', function () use ($dockyard) {
                $this->holdMachine();
                $this->streaming('Starting the Dockyard machine', fn (callable $output) => $dockyard->startMachine($output));
                $this->components->info('The Dockyard machine is running.');
            }],
            'stop' => ['Dockyard machine stopped', function () use ($dockyard) {
                $this->holdMachine();
                $this->streaming('Stopping the Dockyard machine', fn (callable $output) => $dockyard->stopMachine($output));
                $this->components->info('The Dockyard machine stopped. Opening Dockyard starts it again.');
            }],
            'restart' => ['Dockyard machine restarted', function () use ($dockyard) {
                $this->holdMachine();
                $this->streaming('Restarting the Dockyard machine', fn (callable $output) => $dockyard->restartMachine($output));
                $this->components->info('The Dockyard machine is running.');
            }],
            'recover' => ['Dockyard machine started again', function () use ($dockyard) {
                $this->holdMachine();
                $this->streaming('Starting the Dockyard machine again', fn (callable $output) => $dockyard->recoverMachine($output));
                $this->components->info('The Dockyard machine is running, and so is what was running before it stopped.');
            }],
            'configure' => ['Dockyard machine changed', function () use ($dockyard) {
                $this->holdMachine();
                $resources = $this->resourceOptions($dockyard->machineResources() ?? $dockyard->proposedResources());
                $mounts = array_values(array_filter((array) $this->option('mount'), is_string(...))) ?: null;
                $this->streaming('Changing the Dockyard machine', fn (callable $output) => $dockyard->configureMachine($resources, $mounts, $output));
                $this->components->info('The Dockyard machine is running with the new values.');
            }],
            'use' => ['Container runtime changed', function () use ($dockyard) {
                $this->holdMachine();
                $mode = RuntimeMode::tryFrom((string) $this->option('mode'))
                    ?? throw new DockyardException('--mode must be external or managed.');
                $this->streaming('Changing the Docker Dockyard uses', fn (callable $output) => $dockyard->useRuntimeMode($mode, $output));
                $this->components->info($mode === RuntimeMode::Managed ? 'Dockyard uses its own machine.' : 'Dockyard uses your own Docker.');
            }],
            'delete' => ['Dockyard machine deleted', function () use ($dockyard) {
                $this->holdMachine();
                $this->streaming('Deleting the Dockyard machine', fn (callable $output) => $dockyard->deleteMachine($output));
                $this->components->info('The Dockyard machine was deleted. Dockyard uses your own Docker again.');
            }],
        ]);
    }

    /**
     * Keep the machine off the app's `runtime` operation until this command
     * ends.
     *
     * @throws DockyardException when the app or another command is working on it
     */
    private function holdMachine(): void
    {
        $this->hold(OperationKey::runtime(), 'the Dockyard machine');
    }

    private function showStatus(Dockyard $dockyard): void
    {
        $mode = $dockyard->runtimeMode();
        $this->components->twoColumnDetail('Mode', $this->describedMode($mode));

        $folders = $dockyard->sharedFolders();
        $this->components->twoColumnDetail('Shared folders', $folders === null ? '<fg=gray>unknown</>' : implode(', ', $folders));

        if ($mode === RuntimeMode::External) {
            return;
        }

        $machine = $dockyard->machineStatus();
        $this->components->twoColumnDetail('Machine', $this->coloredState($machine->state));

        if ($machine->resources !== null) {
            $this->components->twoColumnDetail('CPUs', (string) $machine->resources->cpus);
            $this->components->twoColumnDetail('Memory', "{$machine->resources->memory} GB");
            $this->components->twoColumnDetail('Disk', "{$machine->resources->disk} GB");
        }
    }
}
