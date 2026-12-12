<?php

namespace App\Livewire\Settings;

use App\Dockyard\Dockyard;
use App\Dockyard\Environment\CheckFix;
use App\Dockyard\Environment\InstallStep;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\ManagesSetup;
use App\Livewire\Concerns\ShowsOperationLogs;
use App\Livewire\Concerns\StartsTheMachine;
use App\Livewire\ContainerLogs;
use App\View\ActionButton;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Js;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The environment card of Settings (patrones.md#entorno): the environment
 * checks of the mode in use, the same as the setup assistant and `dockyard
 * doctor`, with what fixes each one, plus the router and the data folder.
 */
class Environment extends Component
{
    use InteractsWithDesktop;
    use ManagesSetup;
    use ShowsOperationLogs;
    use StartsTheMachine;

    /**
     * What the checks found and where the home is. Asking the system costs
     * a few processes, so they run when the page opens, on «Volver a
     * comprobar» and when something they depend on changes (see
     * hydrate()), not on every poll.
     *
     * @var array{checks: list<array{id: string, state: string, title: string, explanation: string, fix: string|null}>, plan: list<string>, updatable: list<string>, dockerAnswered: bool, home: array{path: string, network: bool, synced_by: string|null}, checkedAt: int}
     */
    #[Locked]
    public array $environment;

    public bool $confirmingUpdate = false;

    public bool $confirmingRotateCa = false;

    public bool $confirmingRemoveCa = false;

    /** The side panel with the router's log (patrones.md#logs-de-los-contenedores). */
    public bool $showingRouterLog = false;

    public function mount(Dockyard $dockyard): void
    {
        $this->check($dockyard);
    }

    /**
     * Check again when what the checks found may be out of date: Docker
     * started or stopped answering, or an operation that fixes one ended
     * after they ran.
     */
    public function hydrate(Dockyard $dockyard, Operations $operations): void
    {
        $endedSince = function (OperationKey $key) use ($operations): bool {
            $finishedAt = $operations->state($key)->finishedAt;

            // The same second counts: timestamps are stored in seconds.
            return $finishedAt !== null && $finishedAt->getTimestamp() >= $this->environment['checkedAt'];
        };

        if ($dockyard->isDockerAvailable() !== $this->environment['dockerAnswered']
            || $endedSince(OperationKey::certificateAuthority())
            || $endedSince(OperationKey::cli())
            || $endedSince(OperationKey::setup())
            || $endedSince(OperationKey::runtime())) {
            $this->check($dockyard);
        }
    }

    /**
     * Saving the preferences started an operation on the router: show it.
     */
    #[On(Preferences::OPERATION_STARTED)]
    public function showOperation(): void {}

    public function recheck(Dockyard $dockyard): void
    {
        $this->check($dockyard);
    }

    /**
     * «Instalar…»: first the confirmation with the plan, made now.
     */
    public function confirmInstall(Dockyard $dockyard): void
    {
        $this->check($dockyard);
        $this->confirmingInstall = $this->environment['plan'] !== [];
    }

    /**
     * «Actualizar herramientas…»: Homebrew updates the formulae Dockyard
     * installed, as the `setup` operation.
     */
    public function updateTools(): void
    {
        $this->confirmingUpdate = false;
        $this->operate(OperationKey::setup(), OperationLabel::UpdatingTools, ['dockyard:setup', '--upgrade']);
    }

    public function routerUp(): void
    {
        $this->controlRouter(OperationLabel::StartingRouter);
    }

    public function routerDown(): void
    {
        $this->controlRouter(OperationLabel::StoppingRouter);
    }

    public function routerReload(): void
    {
        $this->controlRouter(OperationLabel::ReloadingCaddyConfiguration);
    }

    public function untrustCa(): void
    {
        $this->operate(OperationKey::certificateAuthority(), OperationLabel::UntrustingCertificateAuthority, ['dockyard:ca', '--', 'untrust']);
    }

    /**
     * Replace the CA in the background, once confirmed: issuing the
     * certificates takes a while, and macOS asks for the password to trust
     * the new one.
     */
    public function rotateCa(): void
    {
        $this->confirmingRotateCa = false;
        $this->operate(OperationKey::certificateAuthority(), OperationLabel::RenewingCertificateAuthority, ['dockyard:ca', '--', 'rotate']);
    }

    /**
     * Delete the CA in the background, once confirmed.
     */
    public function removeCa(): void
    {
        $this->confirmingRemoveCa = false;
        $this->operate(OperationKey::certificateAuthority(), OperationLabel::DeletingCertificateAuthority, ['dockyard:ca', '--', 'remove']);
    }

    public function revealHome(Dockyard $dockyard): void
    {
        $this->reveal($dockyard->configFolder());
    }

    public function render(Dockyard $dockyard, Operations $operations): View
    {
        $dockerAvailable = $this->environment['dockerAnswered'];
        $router = $dockerAvailable ? $dockyard->routerStatus() : [];
        $routerOperation = $operations->state(OperationKey::router());
        $setup = $operations->state(OperationKey::setup());
        $running = [
            'ca' => $operations->state(OperationKey::certificateAuthority()),
            'cli' => $operations->state(OperationKey::cli()),
            'runtime' => $operations->state(OperationKey::runtime()),
        ];

        // A teardown stops the router too, so its row follows it as closely.
        $busy = $routerOperation->running
            || $setup->running
            || collect($running)->contains(fn (OperationState $operation) => $operation->running)
            || $operations->state(OperationKey::teardown())->running;

        $busyBy = array_map(fn (OperationState $operation) => $operation->running, $running) + ['setup' => $setup->running];

        $setupStatus = match (true) {
            $setup->running => 'running',
            $setup->cancelled => 'cancelled',
            $setup->failed() => 'failed',
            default => 'succeeded',
        };

        return view('livewire.settings.environment', [
            'poll' => $this->pollInterval($busy ? '2s' : '15s', followsLog: $setup->running),
            'dockerAvailable' => $dockerAvailable,
            'checks' => array_map(fn (array $row) => [...$row, 'buttons' => $this->buttons($row, $busyBy)], $this->rowsWhileRunning($running)),
            'busy' => $busyBy,
            'failures' => array_filter([
                'ca' => $running['ca']->failure(),
                'cli' => $running['cli']->failure(),
            ]),
            'routerUp' => ($router['caddy'] ?? null) === 'running',
            'routerBusy' => $routerOperation->running,
            'router' => $this->routerCheck($router, $routerOperation),
            'routerFailure' => $routerOperation->failure(),
            'home' => $this->homeCheck(),
            'logLines' => ContainerLogs::LINES,
            'setup' => $setup->label === null ? null : [
                'status' => $setupStatus,
                // The view shows the log only while running or after a failure.
                'log' => in_array($setupStatus, ['running', 'failed'], true) ? $operations->log(OperationKey::setup()) : '',
                'label' => $setup->label === OperationLabel::UpdatingTools ? __('Update') : __('Installation'),
                'failure' => $setup->cancelled ? null : $setup->failure(),
            ],
        ]);
    }

    /**
     * Install what the mode in use lacks.
     *
     * @return non-empty-list<string>
     */
    protected function setupCommand(Dockyard $dockyard): array
    {
        return ['dockyard:setup', '--mode='.$dockyard->runtimeMode()->value];
    }

    private function check(Dockyard $dockyard): void
    {
        $this->environment = [
            'checks' => $this->checkRows($dockyard->environmentChecks()),
            'plan' => array_map(fn (InstallStep $step) => $step->description()->localized(), $dockyard->installPlan($dockyard->runtimeMode())),
            'updatable' => $dockyard->toolsToUpdate(),
            'dockerAnswered' => $dockyard->isDockerAvailable(),
            'home' => $dockyard->homeStorage(),
            'checkedAt' => now()->getTimestamp(),
        ];
    }

    /**
     * The rows, with the CA, the command or the machine saying what is
     * being done to them while their operation runs.
     *
     * @param  array{ca: OperationState, cli: OperationState, runtime: OperationState}  $running
     * @return list<array{id: string, state: string, title: string, explanation: string, fix: string|null}>
     */
    private function rowsWhileRunning(array $running): array
    {
        $operationOf = ['ca' => 'ca', 'cli' => 'cli', 'running' => 'runtime', 'machine' => 'runtime'];

        return array_map(function (array $row) use ($running, $operationOf): array {
            $operation = isset($operationOf[$row['id']]) ? $running[$operationOf[$row['id']]] : null;

            if ($operation === null || ! $operation->running) {
                return $row;
            }

            return [...$row, 'state' => 'checking', 'explanation' => __(':operation…', ['operation' => $operation->labelText()])];
        }, $this->environment['checks']);
    }

    /**
     * What each row offers to fix or manage what it checks, given its
     * fix and its state, and which operations are running ($busy, by
     * ca, cli, runtime and setup).
     *
     * @param  array{id: string, state: string, title: string, explanation: string, fix: string|null}  $row
     * @param  array<string, bool>  $busy
     * @return list<ActionButton>
     */
    private function buttons(array $row, array $busy): array
    {
        $fix = $row['fix'] !== null ? CheckFix::tryFrom($row['fix']) : null;

        return match ($row['id']) {
            'homebrew', 'tools', 'mkcert' => match (true) {
                $fix === CheckFix::UpgradeFormulae => [new ActionButton(__('Update…'), click: 'confirmInstall', variant: 'primary', icon: 'arrow-path', disabled: $busy['setup'])],
                $row['fix'] !== null => [new ActionButton(__('Install…'), click: 'confirmInstall', variant: 'primary', icon: 'arrow-down-tray', disabled: $busy['setup'])],
                default => [],
            },
            // The card «Entorno de contenedores» changes the mode: it opens its dialog.
            'docker', 'docker-resources' => $fix === CheckFix::UseDockyardMachine
                ? [new ActionButton(__('Use the Dockyard machine…'), click: '$dispatch('.Js::from(ContainerRuntime::USE_DOCKYARD_MACHINE).')')]
                : [],
            'machine', 'running' => match (true) {
                $fix === CheckFix::StartMachine => [new ActionButton(__('Start'), click: 'startMachine', variant: 'primary', icon: 'play', disabled: $busy['runtime'])],
                $fix === CheckFix::CreateMachine && $row['id'] === 'machine' => [new ActionButton(__('Create the machine…'), href: route('onboarding'), navigate: true, variant: 'primary')],
                default => [],
            },
            'ports' => $row['fix'] !== null || $row['state'] === 'warning' ? [new ActionButton(__('Change ports'), href: '#preferences')] : [],
            'ca' => $this->caButtons($fix, $row['state'], $busy['ca']),
            'cli' => [new ActionButton(
                match (true) {
                    $row['state'] === 'ok' => __('Reinstall'),
                    $fix === CheckFix::ReinstallCli => __('Reinstall…'),
                    default => __('Install…'),
                },
                click: 'installCli',
                variant: $row['state'] === 'ok' ? 'ghost' : 'primary',
                icon: 'command-line',
                disabled: $busy['cli'],
            )],
            default => [],
        };
    }

    /**
     * The CA row: create, trust or stop trusting it, and once it exists,
     * renew or delete it.
     *
     * @return list<ActionButton>
     */
    private function caButtons(?CheckFix $fix, string $state, bool $busy): array
    {
        $buttons = match (true) {
            $fix === CheckFix::CreateCa => [new ActionButton(__('Create CA'), click: 'createCa', icon: 'shield-check', disabled: $busy)],
            $fix === CheckFix::TrustCa => [new ActionButton(__('Trust…'), click: 'trustCa', variant: 'primary', icon: 'shield-check', disabled: $busy)],
            $state === 'ok' => [new ActionButton(__('Remove trust'), click: 'untrustCa', variant: 'ghost', disabled: $busy)],
            default => [],
        };

        if ($fix === CheckFix::CreateCa) {
            return $buttons;
        }

        return [
            ...$buttons,
            new ActionButton(__('Renew…'), click: "\$set('confirmingRotateCa', true)", variant: 'ghost', icon: 'arrow-path', disabled: $busy),
            new ActionButton(__('Delete…'), click: "\$set('confirmingRemoveCa', true)", variant: 'danger-ghost', icon: 'trash', disabled: $busy),
        ];
    }

    /**
     * @param  array<string, string>  $router  state of each router container
     * @return array{state: string, description: string}
     */
    private function routerCheck(array $router, OperationState $operation): array
    {
        $state = match (true) {
            ($router['caddy'] ?? null) === 'running' => 'ok',
            $operation->running => 'warning',
            default => 'missing',
        };

        if ($operation->running) {
            return ['state' => $state, 'description' => __(':operation…', ['operation' => $operation->labelText()])];
        }

        $containers = collect($router)->map(fn (string $status, string $container) => "{$container}: {$status}");

        return ['state' => $state, 'description' => $containers->implode(' · ')];
    }

    /**
     * @return array{state: string, description: string}
     */
    private function homeCheck(): array
    {
        $home = $this->environment['home'];
        $path = PathMask::mask($home['path']);

        return match (true) {
            $home['network'] => ['state' => 'warning', 'description' => __(':path is on a network volume. The Dockyard database can be damaged there. Choose a local folder with DOCKYARD_HOME.', ['path' => $path])],
            $home['synced_by'] !== null => ['state' => 'warning', 'description' => __(':path is in a folder that :service syncs. The Dockyard database can be damaged there. Choose a local folder with DOCKYARD_HOME.', ['path' => $path, 'service' => $home['synced_by']])],
            default => ['state' => 'ok', 'description' => __('On a local disk: :path.', ['path' => $path])],
        };
    }

    /**
     * @return list<OperationKey>
     */
    protected function loggableOperations(): array
    {
        return [OperationKey::certificateAuthority(), OperationKey::cli(), OperationKey::router()];
    }
}
