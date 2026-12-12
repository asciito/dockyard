<?php

namespace App\Livewire\Settings;

use App\Desktop\FilePicker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Runtime\MachineState;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Livewire\Concerns\EditsMachineResources;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\StartsTheMachine;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The container runtime card of Settings (patrones.md#entorno-de-contenedores):
 * whose Docker Dockyard uses, with the change of mode, and in managed mode
 * the Dockyard machine with its start, restart and stop, its resources and
 * its shared folders. In external
 * mode, a machine left created can be deleted.
 */
class ContainerRuntime extends Component
{
    use EditsMachineResources;
    use InteractsWithDesktop;
    use StartsTheMachine {
        startMachine as protected;
    }

    /** Asks the card to offer the Dockyard machine (from the card «Entorno»). */
    public const string USE_DOCKYARD_MACHINE = 'dock-use-dockyard-machine';

    /**
     * What Colima said about the machine: its state, its resources (memory
     * and disk in GB) and its shared folders. Asking Colima starts a
     * process, so it is asked when the page opens, on «Volver a comprobar»
     * and when an operation on the machine ended since (see hydrate()), not
     * on every poll. Empty in external mode.
     *
     * @var array{state?: string, exists?: bool, cpus?: int, memory?: int, disk?: int, savedDisk?: int, fixed?: list<string>, folders?: list<string>, limits?: array{minimums: array{cpus: int, memory: int, disk: int}, maximums: array{cpus: int, memory: int, disk: int}}, macMemory?: int, stoppedOnPurpose?: bool, checkedAt: int}
     */
    #[Locked]
    public array $machine = ['checkedAt' => 0];

    public bool $confirmingStop = false;

    public bool $confirmingApply = false;

    public bool $confirmingDelete = false;

    public bool $changingMode = false;

    /** The mode chosen in «Cambiar…». */
    public string $mode = '';

    /**
     * The folders the machine shares besides the fixed ones, as edited.
     * They reach the command as `--mount=`: only the picker and the remove
     * buttons change them.
     *
     * @var list<string>
     */
    #[Locked]
    public array $folders = [];

    public function mount(Dockyard $dockyard): void
    {
        $this->check($dockyard);
        $this->resetForm();
    }

    /**
     * Check again when an operation on the machine ended after the last check.
     */
    public function hydrate(Dockyard $dockyard, Operations $operations): void
    {
        $finishedAt = $operations->state(OperationKey::runtime())->finishedAt;

        // The same second counts: timestamps are stored in seconds.
        if ($finishedAt !== null && $finishedAt->getTimestamp() >= $this->machine['checkedAt']) {
            $this->check($dockyard);
            $this->resetForm();
        }
    }

    public function recheck(Dockyard $dockyard): void
    {
        $this->check($dockyard);
    }

    /**
     * «Iniciar» of the lifecycle buttons, which call `start`: it delegates
     * to startMachine(), so after a failed recovery it recovers.
     */
    public function start(Operations $operations): void
    {
        $this->startMachine($operations);
    }

    public function restart(): void
    {
        $this->operate(OperationKey::runtime(), OperationLabel::RestartingMachine, ['dockyard:runtime', 'restart']);
    }

    /**
     * «Detener» stops every project too: it asks first.
     */
    public function stop(): void
    {
        $this->confirmingStop = true;
    }

    public function stopConfirmed(): void
    {
        $this->confirmingStop = false;
        $this->operate(OperationKey::runtime(), OperationLabel::StoppingMachine, ['dockyard:runtime', 'stop']);
    }

    /**
     * «Añadir carpeta…»: the system's folder picker. A folder inside one
     * already shared is not added.
     */
    public function addFolder(FilePicker $picker): void
    {
        if (! $this->runningInNativeApp()) {
            $this->notify(__('The native folder picker is only available inside the app.'), 'info');

            return;
        }

        $folder = $picker->folder(__('Select a folder to share with the Dockyard machine'), __('Share'));

        if ($folder === null) {
            return;
        }

        $folder = rtrim($folder, '/');

        foreach ([...$this->machine['fixed'] ?? [], ...$this->folders] as $shared) {
            if ($folder === $shared || str_starts_with($folder, $shared.'/')) {
                $this->notify(__(':folder is already shared.', ['folder' => PathMask::mask($folder)]), 'info');

                return;
            }
        }

        $this->folders[] = $folder;
    }

    public function removeFolder(int $index): void
    {
        unset($this->folders[$index]);
        $this->folders = array_values($this->folders);
    }

    /**
     * «Aplicar…»: each value out of its range marks its field; otherwise
     * the confirmation.
     */
    public function confirmApply(Dockyard $dockyard): void
    {
        $this->confirmingApply = $this->validResources($dockyard, $this->machine['savedDisk'] ?? null) !== null;
    }

    /**
     * Restart the machine with the new values, as the `runtime` operation.
     * The fixed folders go too, so that without any other the command
     * shares only them instead of keeping the ones it had.
     */
    public function apply(): void
    {
        $resources = $this->typedResources();
        $this->confirmingApply = false;

        if ($resources === null) {
            return;
        }

        $mounts = array_map(fn (string $folder) => '--mount='.$folder, [...$this->machine['fixed'] ?? [], ...$this->folders]);

        $this->operate(OperationKey::runtime(), OperationLabel::ChangingMachine, [
            'dockyard:runtime', 'configure',
            '--cpus='.$resources->cpus, '--memory='.$resources->memory, '--disk='.$resources->disk,
            ...$mounts,
        ]);
    }

    /**
     * «Usar la máquina de Dockyard…» in the card «Entorno»: the mode dialog
     * with the machine chosen.
     */
    #[On(self::USE_DOCKYARD_MACHINE)]
    public function offerDockyardMachine(): void
    {
        $this->mode = RuntimeMode::Managed->value;
        $this->changingMode = true;
    }

    public function openModeChange(Dockyard $dockyard): void
    {
        $this->mode = $dockyard->runtimeMode()->value;
        $this->changingMode = true;
    }

    /**
     * «Cambiar» in the mode dialog: to the Dockyard machine without one,
     * the assistant creates it; otherwise the change runs as the `runtime`
     * operation.
     */
    public function changeMode(Dockyard $dockyard): void
    {
        $mode = RuntimeMode::tryFrom($this->mode);

        if ($mode === null || $mode === $dockyard->runtimeMode()) {
            return;
        }

        $this->changingMode = false;

        if ($mode === RuntimeMode::Managed && ! ($this->machine['exists'] ?? false)) {
            $this->redirectRoute('onboarding', ['mode' => 'managed'], navigate: true);

            return;
        }

        $this->operate(OperationKey::runtime(), OperationLabel::ChangingRuntime, ['dockyard:runtime', 'use', '--mode='.$mode->value]);
    }

    public function deleteMachine(): void
    {
        $this->confirmingDelete = false;
        $this->operate(OperationKey::runtime(), OperationLabel::DeletingMachine, ['dockyard:runtime', 'delete']);
    }

    public function render(Dockyard $dockyard, Operations $operations): View
    {
        $managed = $dockyard->runtimeMode() === RuntimeMode::Managed;
        $operation = $operations->state(OperationKey::runtime());
        $typed = $this->typedResources(quietly: true);
        $modeChanged = $this->mode !== '' && $this->mode !== ($managed ? RuntimeMode::Managed : RuntimeMode::External)->value;

        return view('livewire.settings.container-runtime', [
            'managed' => $managed,
            'busy' => $operation->running,
            'row' => $managed ? $this->machineRow($operation) : null,
            'lifecycle' => $this->lifecycleState($operation),
            'editable' => $managed && isset($this->machine['savedDisk']),
            'limits' => $this->machine['limits'] ?? null,
            'fixedFolders' => array_map(PathMask::mask(...), $this->machine['fixed'] ?? []),
            'sharedFolders' => array_map(PathMask::mask(...), $this->folders),
            'changed' => $typed !== null && $this->changed($typed),
            'memoryWarning' => $typed !== null && $this->takesHalfTheMemory($this->machine['macMemory'] ?? null),
            'unusedMachine' => ! $managed && ($this->machine['exists'] ?? false),
            'failure' => $operation->failure(),
            'log' => $operation->running || $operation->failed() ? $operations->log(OperationKey::runtime()) : null,
            'logStatus' => $operation->running ? 'running' : 'failed',
            'poll' => $this->pollInterval($operation->running ? '2s' : '15s', followsLog: $operation->running),
            'modes' => array_map(fn (RuntimeMode $mode) => $mode->value, RuntimeMode::cases()),
            'modeChanged' => $modeChanged,
            'leavesDocker' => $modeChanged && ($this->mode === RuntimeMode::External->value || ($this->machine['exists'] ?? false)),
        ]);
    }

    private function check(Dockyard $dockyard): void
    {
        $checkedAt = now()->getTimestamp();

        if ($dockyard->runtimeMode() !== RuntimeMode::Managed) {
            $this->machine = ['exists' => $dockyard->machineResources() !== null, 'checkedAt' => $checkedAt];

            return;
        }

        $status = $dockyard->machineStatus();
        $saved = $dockyard->machineResources();
        $fixed = $dockyard->fixedSharedFolders();

        $this->machine = array_filter([
            'state' => $status->state->value,
            'exists' => $status->exists(),
            'cpus' => $status->resources->cpus ?? $saved?->cpus,
            'memory' => $status->resources->memory ?? $saved?->memory,
            'disk' => $status->resources->disk ?? $saved?->disk,
            'savedDisk' => $saved?->disk,
            'fixed' => $fixed,
            'folders' => array_values(array_diff($dockyard->sharedFolders() ?? [], $fixed)),
            'limits' => $this->resourceRanges($dockyard, $saved?->disk),
            'macMemory' => $dockyard->macMemory(),
            'stoppedOnPurpose' => $dockyard->isMachineStoppedOnPurpose(),
        ], fn (mixed $value) => $value !== null) + ['checkedAt' => $checkedAt];
    }

    /**
     * Put the form back to what the machine has.
     */
    private function resetForm(): void
    {
        $this->cpus = $this->machine['cpus'] ?? null;
        $this->memory = $this->machine['memory'] ?? null;
        $this->disk = $this->machine['disk'] ?? null;
        $this->folders = $this->machine['folders'] ?? [];
        $this->resetErrorBag();
    }

    private function changed(Resources $typed): bool
    {
        return [$typed->cpus, $typed->memory, $typed->disk] !== [$this->machine['cpus'] ?? null, $this->machine['memory'] ?? null, $this->machine['disk'] ?? null]
            || $this->folders !== ($this->machine['folders'] ?? []);
    }

    /**
     * @return array{state: string, description: string}
     */
    private function machineRow(OperationState $operation): array
    {
        if ($operation->running) {
            return ['state' => 'warning', 'description' => __(':operation…', ['operation' => $operation->labelText()])];
        }

        return match (MachineState::tryFrom($this->machine['state'] ?? '')) {
            MachineState::Running => ['state' => 'ok', 'description' => __('Running.')],
            MachineState::Stopped => ['state' => 'missing', 'description' => ($this->machine['stoppedOnPurpose'] ?? false)
                ? __('Stopped from Dockyard. Opening Dockyard starts it again.')
                : __('Stopped.')],
            MachineState::Missing => ['state' => 'error', 'description' => __('It does not exist: it was deleted outside Dockyard.')],
            MachineState::Unknown, null => ['state' => 'error', 'description' => __('Colima did not answer.')],
        };
    }

    /**
     * The state the lifecycle buttons show, or null when they are not offered.
     */
    private function lifecycleState(OperationState $operation): ?string
    {
        if ($operation->running) {
            return null;
        }

        return match (MachineState::tryFrom($this->machine['state'] ?? '')) {
            MachineState::Running => 'running',
            MachineState::Stopped => 'stopped',
            default => null,
        };
    }
}
