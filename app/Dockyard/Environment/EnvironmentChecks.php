<?php

namespace App\Dockyard\Environment;

use App\Dockyard\Certificates\LocalCa;
use App\Dockyard\Cli\CliScript;
use App\Dockyard\Cli\InstalledCli;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Host\Homebrew;
use App\Dockyard\Host\Host;
use App\Dockyard\Router\Router;
use App\Dockyard\Runtime\MachineState;
use App\Dockyard\Runtime\ManagedColima;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Settings;
use App\Dockyard\Support\LocalDomain;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;

/**
 * Whether this Mac has what Dockyard needs, written once for the setup
 * assistant, Settings and `dockyard doctor`. Each check is asked for a
 * mode: the one in use unless another is given, as the assistant does
 * before the user chooses.
 *
 * The checks only read: what they find is fixed by the app.
 * Some ask the system (docker, colima, lsof, security), so they never run
 * while a page renders.
 */
class EnvironmentChecks
{
    /**
     * The oldest version of each tool Dockyard works with, by formula: the
     * one that brought what Dockyard uses. Compose 2.24.4, the `!override`
     * and `!reset` tags of the override; Buildx 0.17.0, the one Compose
     * builds with; Colima 0.9.0, `delete --data`; mkcert 1.4.4, its last
     * release. A version that cannot be read does not block.
     */
    public const MINIMUM_VERSIONS = [
        'docker-compose' => '2.24.4',
        'docker-buildx' => '0.17.0',
        'colima' => '0.9.0',
        'mkcert' => '1.4.4',
    ];

    /**
     * @param  string  $cliPath  where the `dockyard` command is installed (config dockyard.cli_path)
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly Paths $paths,
        private readonly Docker $docker,
        private readonly Runtimes $runtimes,
        private readonly Homebrew $homebrew,
        private readonly Router $router,
        private readonly LocalCa $ca,
        private readonly Host $host,
        private readonly string $cliPath,
    ) {}

    /**
     * Every check, in the order they are shown.
     *
     * @return list<Check>
     */
    public function all(?RuntimeMode $mode = null): array
    {
        return array_map(fn (CheckId $id) => $this->check($id, $mode), CheckId::cases());
    }

    /**
     * The checks Dockyard cannot open without that need no waiting: the
     * docker CLI with Compose and Buildx with the user's Docker; the tools
     * and the machine with the Dockyard machine. `launch` asks them before
     * it starts anything.
     *
     * @return list<Check>
     */
    public function mandatory(?RuntimeMode $mode = null): array
    {
        $mode ??= $this->settings->runtimeMode();

        $ids = match ($mode) {
            RuntimeMode::External => [CheckId::Docker],
            RuntimeMode::Managed => [CheckId::Tools, CheckId::Machine],
        };

        return array_map(fn (CheckId $id) => $this->check($id, $mode), $ids);
    }

    public function check(CheckId $id, ?RuntimeMode $mode = null): Check
    {
        $mode ??= $this->settings->runtimeMode();

        return match ($id) {
            CheckId::Docker => $this->userDocker($mode),
            CheckId::DockerResources => $this->userDockerResources($mode),
            CheckId::Homebrew => $this->homebrew(),
            CheckId::Tools => $this->tools($mode),
            CheckId::Mkcert => $this->mkcert(),
            CheckId::Machine => $this->machine($mode),
            CheckId::Running => $this->running($mode),
            CheckId::Ports => $this->ports(),
            CheckId::Dns => $this->dns(),
            CheckId::Ca => $this->ca(),
            CheckId::Cli => $this->cli(),
        };
    }

    private function userDocker(RuntimeMode $mode): Check
    {
        if ($mode === RuntimeMode::Managed) {
            return $this->onlyWithUserDocker(CheckId::Docker);
        }

        if (! $this->docker->isInstalled()) {
            return Check::failed(CheckId::Docker, new Message('There is no docker command on this Mac.'), CheckFix::UseDockyardMachine);
        }

        $versions = [];

        foreach (array_keys(Homebrew::PLUGIN_FORMULAE) as $plugin) {
            $versions[$plugin] = $this->docker->pluginVersion($plugin);
        }

        $missing = array_keys(array_filter($versions, fn (string|false|null $version) => $version === false));

        if ($missing !== []) {
            return Check::failed(CheckId::Docker, new Message('Your Docker does not have :plugins.', ['plugins' => implode(', ', $missing)]), CheckFix::UseDockyardMachine);
        }

        $outdated = [];

        foreach ($versions as $plugin => $version) {
            if (self::isOutdated(Homebrew::PLUGIN_FORMULAE[$plugin], $version)) {
                $outdated[] = self::outdated($plugin, Homebrew::PLUGIN_FORMULAE[$plugin], (string) $version);
            }
        }

        if ($outdated !== []) {
            return Check::failed(CheckId::Docker, new Message("Your Docker's plugins are older than Dockyard needs. Update your Docker, or use the Dockyard machine:\n:plugins", ['plugins' => $outdated]), CheckFix::UseDockyardMachine);
        }

        return Check::passed(CheckId::Docker, new Message('docker, with Compose and Buildx.'));
    }

    /**
     * A Docker of the user's that gives its containers too little is only
     * warned about.
     */
    private function userDockerResources(RuntimeMode $mode): Check
    {
        if ($mode === RuntimeMode::Managed) {
            return $this->onlyWithUserDocker(CheckId::DockerResources);
        }

        $capacity = $this->runtimes->external()->capacity();

        if ($capacity === null) {
            return Check::notApplicable(CheckId::DockerResources, new Message('Known once Docker answers.'));
        }

        $parameters = ['cpus' => $capacity['cpus'], 'memory' => $capacity['memory']];

        if (Resources::fallsShort($capacity['cpus'], $capacity['memory'])) {
            return Check::warning(CheckId::DockerResources, new Message('Your Docker has :cpus CPUs and :memory GB of memory: short for a project with its database. The Dockyard machine can have more.', $parameters), CheckFix::UseDockyardMachine);
        }

        return Check::passed(CheckId::DockerResources, new Message(':cpus CPUs and :memory GB of memory.', $parameters));
    }

    private function homebrew(): Check
    {
        if ($this->homebrew->isInstalled()) {
            return Check::passed(CheckId::Homebrew, new Message('Installed.'));
        }

        return Check::failed(CheckId::Homebrew, new Message('Dockyard installs its tools with Homebrew, which is not installed.'), CheckFix::InstallHomebrew);
    }

    private function tools(RuntimeMode $mode): Check
    {
        if ($mode === RuntimeMode::External) {
            return $this->onlyWithDockyardMachine(CheckId::Tools);
        }

        return $this->formulae(CheckId::Tools, Homebrew::MACHINE_FORMULAE);
    }

    private function mkcert(): Check
    {
        return $this->formulae(CheckId::Mkcert, Homebrew::CERTIFICATE_FORMULAE);
    }

    /**
     * @param  list<string>  $formulae
     */
    private function formulae(CheckId $id, array $formulae): Check
    {
        $missing = array_values(array_filter($formulae, fn (string $formula) => ! $this->homebrew->has($formula)));

        if ($missing !== []) {
            return Check::failed($id, new Message('Not installed with Homebrew: :formulae.', ['formulae' => implode(', ', $missing)]), CheckFix::InstallFormulae, $missing);
        }

        $outdated = array_values(array_filter($formulae, fn (string $formula) => self::isOutdated($formula, $this->homebrew->version($formula))));

        if ($outdated !== []) {
            return Check::failed($id, new Message("Older than Dockyard needs, to be updated with Homebrew:\n:formulae", [
                'formulae' => array_map(fn (string $formula) => self::outdated($formula, $formula, (string) $this->homebrew->version($formula)), $outdated),
            ]), CheckFix::UpgradeFormulae, $outdated);
        }

        return Check::passed($id, new Message('Installed with Homebrew: :formulae.', ['formulae' => implode(', ', $formulae)]));
    }

    /**
     * Whether $version of $formula is older than the one Dockyard needs. A
     * tool without a minimum, or whose version is unknown, is not.
     */
    private static function isOutdated(string $formula, string|false|null $version): bool
    {
        $minimum = self::MINIMUM_VERSIONS[$formula] ?? null;

        return $minimum !== null && is_string($version) && version_compare($version, $minimum, '<');
    }

    /**
     * «colima 0.8.1 (Dockyard needs 0.9.0)».
     */
    private static function outdated(string $tool, string $formula, string $version): Message
    {
        return new Message(':tool :version (Dockyard needs :minimum)', [
            'tool' => $tool,
            'version' => $version,
            'minimum' => self::MINIMUM_VERSIONS[$formula],
        ]);
    }

    private function machine(RuntimeMode $mode): Check
    {
        if ($mode === RuntimeMode::External) {
            return $this->onlyWithDockyardMachine(CheckId::Machine);
        }

        $status = $this->managed()->status();

        return match (true) {
            $status->state === MachineState::Unknown && $this->homebrew->has('colima') => Check::failed(CheckId::Machine, new Message('Colima did not say how the Dockyard machine is.')),
            ! $status->exists() => Check::failed(CheckId::Machine, new Message('The Dockyard machine has not been created yet.'), CheckFix::CreateMachine),
            default => Check::passed(CheckId::Machine, new Message(':cpus CPUs, :memory GB of memory and :disk GB of disk.', [
                'cpus' => $status->resources->cpus ?? 0,
                'memory' => $status->resources->memory ?? 0,
                'disk' => $status->resources->disk ?? 0,
            ])),
        };
    }

    private function running(RuntimeMode $mode): Check
    {
        if ($mode === RuntimeMode::External) {
            return $this->docker->available()
                ? Check::passed(CheckId::Running, new Message('Docker answers.'))
                : Check::failed(CheckId::Running, $this->runtimes->external()->notAnswering());
        }

        return match ($this->managed()->status()->state) {
            MachineState::Running => Check::passed(CheckId::Running, new Message('The Dockyard machine is running.')),
            MachineState::Stopped => Check::failed(CheckId::Running, new Message('The Dockyard machine is stopped.'), CheckFix::StartMachine),
            MachineState::Missing => Check::failed(CheckId::Running, new Message('The Dockyard machine starts once it is created.'), CheckFix::CreateMachine),
            MachineState::Unknown => Check::failed(CheckId::Running, new Message('Colima did not say how the Dockyard machine is.')),
        };
    }

    /**
     * The router's ports are free, or held by the router itself. One taken
     * by another program names it: the router could not start.
     */
    private function ports(): Check
    {
        [$http, $https] = $this->settings->routerPorts();
        $ports = ['http' => $http, 'https' => $https];

        if ($this->router->isRunning()) {
            return Check::passed(CheckId::Ports, new Message('The router listens on ports :http and :https.', $ports));
        }

        $taken = array_values(array_filter($ports, fn (int $port) => $this->host->portInUse($port)));

        if ($taken === []) {
            return Check::passed(CheckId::Ports, new Message('Ports :http and :https are free.', $ports));
        }

        return Check::warning(CheckId::Ports, new Message("Other programs use the router's ports:\n:ports", [
            'ports' => array_map($this->portTakenBy(...), $taken),
        ]), CheckFix::ChangeRouterPorts);
    }

    private function portTakenBy(int $port): Message
    {
        $pid = $this->host->listenerOf($port);
        $process = $pid === null ? null : $this->host->processName($pid);

        return $process === null
            ? new Message('port :port, by a program macOS does not name', ['port' => $port])
            : new Message('port :port, by :process (PID :pid)', ['port' => $port, 'process' => $process, 'pid' => (int) $pid]);
    }

    private function dns(): Check
    {
        if ($this->host->resolves(LocalDomain::for('dockyard-check'))) {
            return Check::passed(CheckId::Dns, new Message('The system resolves *.localhost to 127.0.0.1; there is no need for a resolver or for editing /etc/hosts.'));
        }

        return Check::warning(CheckId::Dns, new Message('The system did not resolve dockyard-check.localhost to 127.0.0.1.'));
    }

    /**
     * Whether the local CA exists and macOS trusts it, asked through LocalCa.
     */
    private function ca(): Check
    {
        if (! $this->ca->exists()) {
            return Check::warning(CheckId::Ca, new Message('Not created yet. It is created with the first certificate.'), CheckFix::CreateCa);
        }

        if ($this->ca->needsTrust()) {
            return Check::warning(CheckId::Ca, new Message('Created, but macOS does not trust it yet: browsers will show warnings.'), CheckFix::TrustCa);
        }

        return Check::passed(CheckId::Ca, new Message('macOS trusts it for your user (login keychain). Firefox uses its own store.'));
    }

    private function cli(): Check
    {
        $path = ['path' => $this->cliPath];

        if ($this->host->isCliInstalled($this->cliPath, CliScript::forThisApp($this->paths->home()))) {
            return Check::passed(CheckId::Cli, new Message('Installed in :path. Use “dockyard link” inside a project.', $path));
        }

        $script = $this->host->installedCliScript($this->cliPath);

        if ($script === null) {
            return Check::warning(CheckId::Cli, new Message('Install it in :path to register projects from the terminal.', $path), CheckFix::InstallCli);
        }

        return Check::warning(CheckId::Cli, $this->whyCliIsNotThisApps($script), CheckFix::ReinstallCli);
    }

    /**
     * Why the command installed at cliPath, whose file holds $script, is not
     * this app's: the app it points to was moved or deleted (the command
     * fails), it is another copy of Dockyard, or another version of this one.
     */
    private function whyCliIsNotThisApps(string $script): Message
    {
        $installed = InstalledCli::fromScript($script);
        $path = ['path' => $this->cliPath];

        return match (true) {
            $installed === null => new Message('Something that is not the Dockyard command is in :path. Reinstalling replaces it.', $path),
            $installed->isGone() => new Message('The command in :path points to a Dockyard that is no longer at :app: it was moved or deleted, so the command fails. Reinstall it.', [...$path, 'app' => $installed->app()]),
            ! $installed->runs(base_path('artisan')) => new Message('The command in :path runs the Dockyard at :app. Reinstall it to use this one.', [...$path, 'app' => $installed->app()]),
            default => new Message('The command in :path is from another version of Dockyard. Reinstall it to bring it up to date.', $path),
        };
    }

    private function managed(): ManagedColima
    {
        return $this->runtimes->managed();
    }

    private function onlyWithUserDocker(CheckId $id): Check
    {
        return Check::notApplicable($id, new Message('Only with your own Docker.'));
    }

    private function onlyWithDockyardMachine(CheckId $id): Check
    {
        return Check::notApplicable($id, new Message('Only with the Dockyard machine.'));
    }
}
