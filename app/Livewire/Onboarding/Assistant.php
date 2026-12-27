<?php

namespace App\Livewire\Onboarding;

use App\Dockyard\Dockyard;
use App\Dockyard\Environment\Check;
use App\Dockyard\Environment\CheckFix;
use App\Dockyard\Environment\CheckId;
use App\Dockyard\Environment\CheckStatus;
use App\Dockyard\Environment\InstallStep;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Sharing\ShareProvider;
use App\Livewire\Concerns\EditsMachineResources;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\ManagesSetup;
use App\View\ActionButton;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The setup assistant (docs/diseno/patrones.md#asistente-de-primer-uso):
 * checks this Mac, lets the user choose which Docker Dockyard uses and with
 * what resources, asks before installing what is missing and shows it being
 * installed. It opens once per installation, and again when opening
 * Dockyard found a mandatory check failing (Onboarding).
 *
 * Checking asks the system, so it never runs while the page renders: the
 * view shows «Checking this Mac…» and asks for it in its own request
 * (x-init), and keeps what it found in locked properties.
 */
#[Layout('layouts.recovery')]
class Assistant extends Component
{
    use EditsMachineResources;
    use InteractsWithDesktop;
    use ManagesSetup;

    /** Dispatched when the step changes: the view moves the focus to its h1. */
    public const STEP_CHANGED = 'dock-assistant-step';

    /** welcome, docker, resources, sharing, install or checks. */
    #[Locked]
    public string $step = 'welcome';

    /** What it is checking before it can show $step: nothing, the Docker step's or the install step's checks, or the checks of the last step. */
    #[Locked]
    public ?string $checking = null;

    /** Opened again once it was completed, or by a failing check: the mode is not chosen here. */
    #[Locked]
    public bool $reopened = false;

    /** external or managed; empty until chosen. */
    public string $mode = '';

    /**
     * The tunnels to install for sharing projects (ShareProvider values). None is needed.
     *
     * @var list<string>
     */
    public array $tunnels = [];

    /**
     * What it found of the user's Docker and of this Mac, for the Docker step.
     *
     * @var array{installed: bool, answers: bool, usable: bool, cpus: int|null, memory: int|null, machineDoesNotFit: string|null, warning: string|null}|null
     */
    #[Locked]
    public ?array $found = null;

    /**
     * The checks the install step lists and what installing would do.
     *
     * @var array{rows: list<array{id: string, state: string, title: string, explanation: string, recheck: bool}>, plan: list<string>}|null
     */
    #[Locked]
    public ?array $install = null;

    /**
     * The checks of the last step, and when each operation it launches had
     * last ended as they ran (a timestamp, or null).
     *
     * @var array{rows: list<array{id: string, state: string, title: string, explanation: string, fix: string|null}>, endings: array<string, int|null>}|null
     */
    #[Locked]
    public ?array $checks = null;

    /**
     * The range of each resource on this Mac, and its memory in GB, found
     * when the resources step opens.
     *
     * @var array{minimums: array{cpus: int, memory: int, disk: int}, maximums: array{cpus: int, memory: int, disk: int}, macMemory: int}|null
     */
    #[Locked]
    public ?array $limits = null;

    /** Nothing was missing: the stepper shows the install step as skipped. */
    #[Locked]
    public bool $installSkipped = false;

    /** Installing has been asked for in this window: the install step shows the operation. */
    #[Locked]
    public bool $installing = false;

    public bool $confirmingCancel = false;

    public function mount(Dockyard $dockyard, Operations $operations): void
    {
        // The window opened again while installing: it shows the installation (not an update of the tools).
        $setup = $operations->state(OperationKey::setup());

        if ($setup->running && $setup->label !== OperationLabel::UpdatingTools) {
            $this->reopened = $dockyard->onboardingCompleted();
            $this->mode = $dockyard->runtimeMode()->value;
            $this->step = 'install';
            $this->installing = true;

            return;
        }

        // From Settings, to the Dockyard machine without one: the steps that create it.
        if (request()->query('mode') === RuntimeMode::Managed->value && $dockyard->runtimeMode() === RuntimeMode::External) {
            $this->mode = RuntimeMode::Managed->value;
            $this->goTo('docker', checking: 'docker');

            return;
        }

        if (! $dockyard->onboardingCompleted() && $dockyard->pendingCheck() === null) {
            return;
        }

        $this->reopened = true;
        $this->mode = $dockyard->runtimeMode()->value;

        // From the card that shares a project, without a tunnel installed.
        if (request()->query('step') === 'sharing' && $dockyard->pendingCheck() === null) {
            $this->step = 'sharing';

            return;
        }

        // Opened from Settings it shows what is missing first, if anything is.
        $this->step = $dockyard->pendingCheck() !== null ? 'install' : 'checks';
        $this->checking = 'install';
    }

    /**
     * «Empezar»: check what Docker this Mac has.
     */
    public function begin(): void
    {
        $this->goTo('docker', checking: 'docker');
    }

    /**
     * Run the checks the current step waits for (x-init).
     */
    public function inspect(Dockyard $dockyard, Operations $operations): void
    {
        match ($this->checking) {
            'docker' => $this->inspectDocker($dockyard),
            'install' => $this->inspectInstall($dockyard),
            'checks' => $this->inspectChecks($dockyard, $operations),
            default => null,
        };
    }

    public function back(): void
    {
        $this->resetErrorBag();

        match ($this->step) {
            'docker' => $this->goTo('welcome'),
            'resources' => $this->goTo('docker'),
            'sharing' => $this->reopened ? null : $this->goTo($this->mode === RuntimeMode::Managed->value ? 'resources' : 'docker'),
            'install' => $this->goTo('sharing'),
            'checks' => $this->reopened ? null : $this->goTo('sharing'),
            default => null,
        };
    }

    /**
     * «Continuar» on the Docker step: to the resources with the Dockyard
     * machine, else to sharing.
     */
    public function chooseMode(Dockyard $dockyard): void
    {
        $mode = RuntimeMode::tryFrom($this->mode);

        if ($mode === null || ! in_array($mode, $this->modesOffered(), true)) {
            return;
        }

        if ($mode === RuntimeMode::Managed) {
            if ($this->cpus === null) {
                $proposed = $dockyard->proposedResources();
                [$this->cpus, $this->memory, $this->disk] = [$proposed->cpus, $proposed->memory, $proposed->disk];
            }

            $this->limits = [...$this->resourceRanges($dockyard), 'macMemory' => $dockyard->macMemory()];

            $this->goTo('resources');

            return;
        }

        $this->goTo('sharing');
    }

    /**
     * «Continuar» on the resources step: each value out of its range marks
     * its field and does not go on.
     */
    public function chooseResources(Dockyard $dockyard): void
    {
        if ($this->validResources($dockyard) !== null) {
            $this->goTo('sharing');
        }
    }

    /**
     * «Continuar» on the sharing step, with the tunnels to install or none:
     * to what is missing.
     */
    public function chooseTunnels(): void
    {
        if ($this->step === 'sharing') {
            $this->checking = 'install';
        }
    }

    /**
     * «Cambiar de Docker» on the install step.
     */
    public function changeDocker(): void
    {
        $this->chooseModeAgain();
    }

    /**
     * «Volver a comprobar» in a row the user fixes by hand (their Docker).
     */
    public function recheckInstall(): void
    {
        $this->checking = 'install';
    }

    /**
     * «Reintentar» after a failure: install only what is still missing.
     */
    public function retryInstall(Dockyard $dockyard): void
    {
        $this->installing = false;
        $this->inspectInstall($dockyard);

        if ($this->step === 'install' && $this->install !== null && $this->install['plan'] !== []) {
            $this->installMissing($dockyard);
        }
    }

    /**
     * «Volver» after a failure: back to what is missing.
     */
    public function leaveFailure(): void
    {
        $this->installing = false;
        $this->checking = 'install';
    }

    public function cancelInstall(Operations $operations): void
    {
        $operations->cancel(OperationKey::setup());
        $this->confirmingCancel = false;
    }

    /**
     * «Volver a comprobar» on the last step.
     */
    public function recheck(): void
    {
        $this->checking = 'checks';
    }

    /**
     * «Terminar»: remember the assistant was completed, start what Dockyard
     * starts when it opens and go to the projects.
     */
    public function finish(Dockyard $dockyard): void
    {
        if ($this->step !== 'checks') {
            return;
        }

        $dockyard->completeOnboarding();

        if ($dockyard->needsLaunch()) {
            $this->handLaunchToSupervisor();
        }

        $this->notify(__('Dockyard is ready.'));
        $this->redirectRoute('projects.index', navigate: true);
    }

    /**
     * Catch up with the operations that ended since the last request: a
     * setup that ended well in this window checks again and goes on, and
     * the last step checks again after an operation it launched.
     */
    public function hydrate(Operations $operations): void
    {
        $setup = $operations->state(OperationKey::setup());

        if ($this->step === 'install' && $this->installing && $setup->successful === true && ! $setup->running) {
            $this->installing = false;
            $this->checking = 'install';
        }

        $this->recheckAfterOperations($operations);
    }

    public function render(Dockyard $dockyard, Operations $operations): View
    {
        $setup = $operations->state(OperationKey::setup());
        $installing = $this->step === 'install' && $this->installing;
        $installingState = $installing ? $this->installingState($setup, $operations) : null;
        [$title, $explanation] = $this->heading($installingState);

        return view('livewire.onboarding.assistant', [
            'title' => $title,
            'explanation' => $explanation,
            'steps' => $this->step === 'welcome' ? [] : $this->stepperSteps(),
            'modes' => array_map(fn (RuntimeMode $mode) => $mode->value, $this->modesOffered()),
            'externalDescription' => $this->found !== null && $this->found['answers'] && $this->found['cpus'] !== null
                ? __('Docker Desktop, OrbStack or your Colima, as it is. Dockyard only installs mkcert. :cpus CPU and :memory GB.', ['cpus' => $this->found['cpus'], 'memory' => $this->found['memory']])
                : __('Docker Desktop, OrbStack or your Colima, as it is. Dockyard only installs mkcert.'),
            'tunnelOptions' => $this->step === 'sharing' ? $this->tunnelOptions($dockyard) : [],
            'checkRows' => array_map(fn (array $row) => [...$row, 'button' => $this->checkButton($row['fix'])], $this->checks['rows'] ?? []),
            'back' => $this->backButton($installingState),
            'next' => $this->nextButton($installingState),
            'installingState' => $installingState,
            'memoryWarning' => $this->step === 'resources' && $this->takesHalfTheMemory($this->limits['macMemory'] ?? null),
            'poll' => $installing && $setup->running ? $this->pollInterval('1s', followsLog: true) : $this->pollInterval('3s'),
        ])->title(__('Set up Dockyard'));
    }

    /**
     * The title of the current step and the sentence under it, if any.
     *
     * @param  array{running: bool, status: string}|null  $installingState
     * @return array{0: string, 1: string|null}
     */
    private function heading(?array $installingState): array
    {
        return match ($this->step) {
            'welcome' => [__('Welcome to Dockyard'), __('Dockyard checks that this Mac has what it needs and installs what is missing. You do not have to open a terminal.')],
            'docker' => [__('Which Docker does Dockyard use?'), match (true) {
                $this->found === null => null,
                ! $this->found['installed'] => __('There is no Docker on this Mac: Dockyard will use its own machine.'),
                ! $this->found['answers'] => __('There is Docker on this Mac, but it does not answer. Start it and choose “Use my Docker”, or let Dockyard use its own.'),
                default => __('Dockyard found Docker on this Mac. You can use it or let Dockyard have its own.'),
            }],
            'resources' => [__('Resources of the machine'), __('The machine does not exist yet: choose what it is created with. You can change them later in Settings.')],
            'sharing' => [__('Will you share projects on the internet?'), __('Choose what Dockyard installs to give a project a public address. It is optional, and you can come back to this step from Settings.')],
            'install' => match (true) {
                $installingState === null => [__('Something is missing'), __('Dockyard can install it with Homebrew.')],
                ! $installingState['running'] && $installingState['status'] !== 'succeeded' => [__('Could not install'), null],
                default => [__('Installing'), null],
            },
            default => [__('Almost ready'), __('What is left does not stop you from using Dockyard: you can fix it now or later, in Settings.')],
        };
    }

    /**
     * What fixes a row of the last step from here, if anything does.
     */
    private function checkButton(?string $fix): ?ActionButton
    {
        return match (CheckFix::tryFrom((string) $fix)) {
            CheckFix::CreateCa => new ActionButton(__('Create CA'), click: 'createCa', icon: 'shield-check'),
            CheckFix::TrustCa => new ActionButton(__('Trust…'), click: 'trustCa', variant: 'primary', icon: 'shield-check'),
            CheckFix::InstallCli => new ActionButton(__('Install…'), click: 'installCli', variant: 'primary', icon: 'command-line'),
            CheckFix::ReinstallCli => new ActionButton(__('Reinstall…'), click: 'installCli', variant: 'primary', icon: 'command-line'),
            default => null,
        };
    }

    /**
     * The button on the left of the bottom bar: cancel or leave the
     * installation, change the Docker, or go back a step.
     *
     * @param  array{running: bool, status: string}|null  $installingState
     */
    private function backButton(?array $installingState): ?ActionButton
    {
        $checking = $this->checking !== null;

        return match (true) {
            $this->step === 'install' && $installingState !== null => match (true) {
                $installingState['running'] => new ActionButton(__('Cancel installation'), click: "\$set('confirmingCancel', true)", variant: 'ghost'),
                $installingState['status'] !== 'succeeded' => new ActionButton(__('Back'), click: 'leaveFailure', variant: 'ghost'),
                default => null,
            },
            $this->step === 'install' => new ActionButton(__('Change Docker'), click: 'changeDocker', variant: 'ghost', disabled: $checking || $this->reopened),
            $this->step === 'welcome', in_array($this->step, ['sharing', 'checks'], true) && $this->reopened => null,
            default => new ActionButton(__('Back'), click: 'back', variant: 'ghost', disabled: $checking),
        };
    }

    /**
     * The button on the right of the bottom bar, that moves the steps on.
     *
     * @param  array{running: bool, status: string}|null  $installingState
     */
    private function nextButton(?array $installingState): ?ActionButton
    {
        $checking = $this->checking !== null;

        return match (true) {
            $this->step === 'docker' => new ActionButton(__('Continue'), click: 'chooseMode', variant: 'primary', disabled: $checking || $this->mode === ''),
            $this->step === 'resources' => new ActionButton(__('Continue'), click: 'chooseResources', variant: 'primary', disabled: $checking),
            $this->step === 'sharing' => new ActionButton(__('Continue'), click: 'chooseTunnels', variant: 'primary', disabled: $checking),
            $this->step === 'install' && $installingState !== null => ! $installingState['running'] && $installingState['status'] !== 'succeeded'
                ? new ActionButton(__('Retry'), click: 'retryInstall', variant: 'primary')
                : null,
            $this->step === 'install' => $this->install !== null && $this->install['plan'] !== []
                ? new ActionButton(__('Install…'), click: "\$set('confirmingInstall', true)", variant: 'primary', disabled: $checking)
                : null,
            $this->step === 'checks' => new ActionButton(__('Finish'), click: 'finish', variant: 'primary', disabled: $checking),
            default => null,
        };
    }

    /**
     * «Volver» to a step already done or skipped, from the stepper: it
     * changes the step and undoes nothing.
     */
    public function revisit(string $step): void
    {
        $keys = $this->visibleSteps();
        $target = array_search($step, $keys, true);
        $current = array_search($this->step, $keys, true);

        if ($target === false || $current === false || $target >= $current || $this->checking !== null || $this->installing) {
            return;
        }

        $this->resetErrorBag();
        $this->goTo($step, checking: match ($step) {
            'docker' => $this->found === null ? 'docker' : null,
            'install' => 'install',
            default => null,
        });
    }

    /**
     * The steps this user sees, without the welcome: the resources only with
     * the Dockyard machine, and neither them nor the Docker when it was
     * reopened.
     *
     * @return list<string>
     */
    private function visibleSteps(): array
    {
        $steps = $this->reopened ? [] : ['docker'];

        if (! $this->reopened && $this->mode === RuntimeMode::Managed->value) {
            $steps[] = 'resources';
        }

        return [...$steps, 'sharing', 'install', 'checks'];
    }

    /**
     * The steps as the stepper shows them: done before the current one,
     * pending after it, and the install step skipped when nothing was
     * missing.
     *
     * @return list<array{key: string, label: string, state: string}>
     */
    private function stepperSteps(): array
    {
        $labels = [
            'docker' => __('Docker'),
            'resources' => __('Resources'),
            'sharing' => __('Share'),
            'install' => __('Install'),
            'checks' => __('Checks'),
        ];
        $keys = $this->visibleSteps();
        $current = (int) array_search($this->step, $keys, true);

        return array_map(fn (string $key, int $index) => [
            'key' => $key,
            'label' => $labels[$key],
            'state' => match (true) {
                $index === $current => 'current',
                $key === 'install' && $this->installSkipped => 'skipped',
                $index < $current => 'completed',
                default => 'pending',
            },
        ], $keys, array_keys($keys));
    }

    /**
     * The modes the Docker step offers: no machine on a Mac too small for
     * it, and no user's Docker where there is none.
     *
     * @return list<RuntimeMode>
     */
    private function modesOffered(): array
    {
        if ($this->reopened) {
            $mode = RuntimeMode::tryFrom($this->mode);

            return $mode === null ? [] : [$mode];
        }

        if ($this->found === null) {
            return [];
        }

        if ($this->found['machineDoesNotFit'] !== null) {
            return [RuntimeMode::External];
        }

        return $this->found['installed'] ? [RuntimeMode::External, RuntimeMode::Managed] : [RuntimeMode::Managed];
    }

    private function inspectDocker(Dockyard $dockyard): void
    {
        $docker = $dockyard->userDocker();
        $doesNotFit = $dockyard->machineDoesNotFit();
        $resources = $docker['answers'] ? $dockyard->environmentCheck(CheckId::DockerResources, RuntimeMode::External) : null;

        $this->found = [
            ...$docker,
            'machineDoesNotFit' => $doesNotFit?->localized(),
            'warning' => $resources?->status === CheckStatus::Warning ? $resources->explanation->localized() : null,
        ];

        if ($this->mode === '') {
            $this->mode = match (true) {
                $doesNotFit !== null => RuntimeMode::External->value,
                ! $docker['installed'] => RuntimeMode::Managed->value,
                $docker['usable'] => RuntimeMode::External->value,
                default => '',
            };
        }

        $this->checking = null;
    }

    private function inspectInstall(Dockyard $dockyard): void
    {
        $mode = $this->chosenMode($dockyard);

        if ($mode === null) {
            return;
        }

        $tunnels = $this->missingTunnels($dockyard);
        $plan = $dockyard->installPlan($mode, $this->reopened ? null : $this->typedResources(), $tunnels);
        $rows = [];

        foreach ($dockyard->environmentChecks($mode) as $check) {
            if ($check->blocks() && $this->installShows($check)) {
                $rows[] = [
                    'id' => $check->id->value,
                    'state' => 'error',
                    'title' => $check->id->title()->localized(),
                    'explanation' => PathMask::mask($check->explanation->localized()),
                    'recheck' => $check->fix === null || $check->fix === CheckFix::UseDockyardMachine,
                ];
            }
        }

        foreach ($tunnels as $tunnel) {
            $rows[] = [
                'id' => "tunnel-{$tunnel->value}",
                'state' => 'missing',
                'title' => $tunnel->label(),
                'explanation' => __('To share projects on the internet, as you chose.'),
                'recheck' => false,
            ];
        }

        $this->checking = null;
        $this->install = [
            'rows' => $rows,
            'plan' => array_map(fn (InstallStep $step) => $step->description()->localized(), $plan),
        ];

        if ($rows === [] && $plan === []) {
            $dockyard->clearPendingCheck();
            $this->installSkipped = $this->step !== 'install';
            $this->goTo('checks', checking: 'checks');

            return;
        }

        $this->installSkipped = false;

        if ($this->step !== 'install') {
            $this->goTo('install');
        }
    }

    /**
     * Whether the install step lists $check: what installing fixes, and the
     * mandatory checks of the mode, which also block opening Dockyard.
     */
    private function installShows(Check $check): bool
    {
        return in_array($check->id, [CheckId::Docker, CheckId::Homebrew, CheckId::Tools, CheckId::Mkcert, CheckId::Machine], true);
    }

    private function inspectChecks(Dockyard $dockyard, Operations $operations): void
    {
        // Read before checking: an operation that ends meanwhile checks again.
        $endings = $this->operationEndings($operations);
        $mode = $this->chosenMode($dockyard);

        if ($mode === null) {
            return;
        }

        $rows = $this->checkRows($dockyard->environmentChecks($mode));
        $this->checking = null;
        $this->checks = ['rows' => $rows, 'endings' => $endings];
    }

    /**
     * Check the last step again when an operation it launched (the CA, the
     * `dockyard` command) ended since it ran. It compares the ending, not
     * the time of the checks: an operation that ends in the same second as
     * them would otherwise check again on every render.
     */
    private function recheckAfterOperations(Operations $operations): void
    {
        if ($this->step !== 'checks' || $this->checks === null || $this->checking !== null) {
            return;
        }

        if ($this->operationEndings($operations) !== $this->checks['endings']) {
            $this->checking = 'checks';
        }
    }

    /**
     * When each operation the last step launches last ended.
     *
     * @return array<string, int|null>
     */
    private function operationEndings(Operations $operations): array
    {
        $endings = [];

        foreach ([OperationKey::certificateAuthority(), OperationKey::cli()] as $key) {
            $endings[$key->value()] = $operations->state($key)->finishedAt?->getTimestamp();
        }

        return $endings;
    }

    /**
     * What the install step shows while installing, or once it failed or
     * was cancelled.
     *
     * @return array{running: bool, cancelled: bool, step: string|null, failure: string|null, log: string, status: string}
     */
    private function installingState(OperationState $setup, Operations $operations): array
    {
        return [
            'running' => $setup->running,
            'cancelled' => $setup->cancelled,
            'step' => $setup->step?->localized(),
            'failure' => $setup->failed() && ! $setup->cancelled ? PathMask::mask((string) $setup->failure()) : null,
            'log' => $operations->log(OperationKey::setup()),
            'status' => match (true) {
                $setup->running => 'running',
                $setup->cancelled => 'cancelled',
                $setup->failed() => 'failed',
                default => 'succeeded',
            },
        ];
    }

    /**
     * The command that installs what is missing for the mode chosen. The
     * resources are checked again: any out of its range takes it back to
     * their step, marked.
     *
     * @return non-empty-list<string>|null
     */
    protected function setupCommand(Dockyard $dockyard): ?array
    {
        $mode = $this->chosenMode($dockyard);

        if ($mode === null) {
            return null;
        }

        $command = ['dockyard:setup', '--mode='.$mode->value, ...array_map(fn (ShareProvider $tunnel) => '--tunnel='.$tunnel->value, $this->missingTunnels($dockyard))];

        if ($mode === RuntimeMode::Managed && ! $this->reopened) {
            $resources = $this->validResources($dockyard);

            if ($resources === null) {
                if ($this->limits === null) {
                    $this->chooseModeAgain();
                } else {
                    $this->goTo('resources');
                }

                return null;
            }

            $command = [...$command, '--cpus='.$resources->cpus, '--memory='.$resources->memory, '--disk='.$resources->disk];
        }

        return $command;
    }

    /**
     * What the sharing step offers. A tunnel already on this Mac shows as
     * installed: Dockyard uses it, and never uninstalls it.
     *
     * @return list<array{value: string, name: string, description: string, installed: bool}>
     */
    private function tunnelOptions(Dockyard $dockyard): array
    {
        $installed = $dockyard->tunnels();

        return array_map(fn (ShareProvider $tunnel) => [
            'value' => $tunnel->value,
            'name' => $tunnel->label(),
            'description' => in_array($tunnel, $installed, true)
                ? __('Already installed.')
                : $tunnel->description()->localized(),
            'installed' => in_array($tunnel, $installed, true),
        ], ShareProvider::cases());
    }

    /**
     * The tunnels chosen that are not on this Mac yet.
     *
     * @return list<ShareProvider>
     */
    private function missingTunnels(Dockyard $dockyard): array
    {
        $installed = $dockyard->tunnels();

        return array_values(array_filter(
            ShareProvider::cases(),
            fn (ShareProvider $tunnel) => in_array($tunnel->value, $this->tunnels, true) && ! in_array($tunnel, $installed, true),
        ));
    }

    protected function installStarted(): void
    {
        $this->installing = true;
    }

    /**
     * The mode the steps go on with: the one in use when it was reopened,
     * where it is not chosen (it re-syncs $mode to it), else the one chosen
     * on the Docker step. A mode that step did not offer takes it back
     * there, to choose again.
     */
    private function chosenMode(Dockyard $dockyard): ?RuntimeMode
    {
        if ($this->reopened) {
            $mode = $dockyard->runtimeMode();
            $this->mode = $mode->value;

            return $mode;
        }

        $mode = RuntimeMode::tryFrom($this->mode);

        if ($mode === null || ! in_array($mode, $this->modesOffered(), true)) {
            $this->chooseModeAgain();

            return null;
        }

        return $mode;
    }

    /**
     * Back to the Docker step, checking first what it shows if it has not.
     */
    private function chooseModeAgain(): void
    {
        $this->goTo('docker', checking: $this->found === null ? 'docker' : null);
    }

    private function goTo(string $step, ?string $checking = null): void
    {
        $this->step = $step;
        $this->checking = $checking;
        $this->dispatch(self::STEP_CHANGED);
    }
}
