<?php

namespace App\Dockyard\Docker;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\ContainerRuntime;
use App\Dockyard\Runtime\ExternalDocker;
use App\Dockyard\Support\ContainerStatus;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\TerminalMode;
use Closure;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Sleep;
use SensitiveParameter;

/**
 * The only door to the docker CLI. It says what to ask Docker and what the
 * answer means; DockerProcess runs the processes (binary, environment,
 * timeouts) and ContainerListing reads the listings and keeps the status.
 *
 * In the app's windows, whether Docker answers and what it runs come from
 * the status the supervisor publishes (SharedDockerStatus), so a render
 * runs no process. While that status is stale, Docker is asked once and
 * the answer kept until forgetCache(). Commands and operations always ask
 * Docker: what they decide cannot wait for the supervisor to catch up.
 *
 * Which Docker it reaches is the container runtime's choice (the user's,
 * or the Dockyard machine's socket), asked on every command: the mode can
 * change while the supervisor runs.
 *
 * @phpstan-type Container array{id: string, name: string, service: ?string, state: string, status: string, image: string, ports: string}
 */
class Docker
{
    /**
     * Where `docker compose` runs when it gets no files: by the Compose
     * project name alone. Without files Compose looks for a compose file
     * and a `.env` in its folder and every parent, so from the user's home
     * it would read whatever is there. This folder is always empty on
     * macOS, and neither `/var` nor `/` holds a compose file.
     */
    private const FILELESS_FOLDER = '/var/empty';

    /**
     * What is removed from the environment of that same call: COMPOSE_FILE
     * (and its separator) would give Compose files again, COMPOSE_ENV_FILES
     * env files that may not exist, and COMPOSE_PROFILES has no services to
     * pick from.
     */
    private const FILELESS_ENVIRONMENT = [
        'COMPOSE_FILE' => false,
        'COMPOSE_PATH_SEPARATOR' => false,
        'COMPOSE_ENV_FILES' => false,
        'COMPOSE_PROFILES' => false,
    ];

    private readonly DockerProcess $process;

    private readonly ContainerListing $listing;

    /**
     * @param  list<string>  $searchPaths
     * @param  SharedDockerStatus|null  $shared  the status the supervisor publishes, for the windows only
     * @param  (Closure(): ContainerRuntime)|null  $runtime  the container runtime in use; none reaches the user's Docker
     */
    public function __construct(
        ?string $binary,
        array $searchPaths,
        ?SharedDockerStatus $shared = null,
        ?Closure $runtime = null,
    ) {
        $this->process = new DockerProcess($binary, $searchPaths, $runtime);
        $this->listing = new ContainerListing($this->process, $shared);
    }

    /**
     * Whether there is a docker CLI that can run, configured or found.
     */
    public function isInstalled(): bool
    {
        return $this->process->isInstalled();
    }

    /**
     * Environment for docker: only the allowed variables; every other one the
     * process would inherit is removed (`false`). Output is plain: it goes
     * to logs and the UI.
     *
     * @return array<string, string|false>
     */
    public function env(): array
    {
        return $this->process->env();
    }

    /**
     * Like env(), for output that goes to the user's terminal: Compose keeps
     * its colors and progress (or follows the user's own COMPOSE_ANSI).
     *
     * @return array<string, string|false>
     */
    public function terminalEnv(): array
    {
        return $this->process->terminalEnv();
    }

    /**
     * Run docker with $args, from the user's home unless $cwd is given
     * (compose() runs from FILELESS_FOLDER when it has neither files nor
     * $cwd). A command that fails does not throw (check the result); one
     * that runs past $timeout seconds does.
     *
     * @param  list<string>  $args
     *
     * @throws DockyardException when it times out
     */
    public function run(array $args, ?string $cwd = null, int $timeout = 120, ?callable $output = null): ProcessResult
    {
        return $this->process->run($args, $cwd, $timeout, $output);
    }

    /**
     * Like run(), but a failed command throws with its output, prefixed by
     * $what.
     *
     * @param  list<string>  $args
     *
     * @throws DockyardException
     */
    private function runOrFail(array $args, Message $what, ?string $cwd = null, int $timeout = 120, ?callable $output = null): ProcessResult
    {
        $result = $this->run($args, $cwd, $timeout, $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed($what, $result);
        }

        return $result;
    }

    /**
     * Run `docker compose` for a project. Several files are merged in order
     * (the project's file, then Dockyard's override). With no files and no
     * $cwd, Compose works by the Compose project name alone (see
     * FILELESS_FOLDER). $input goes to its standard input.
     *
     * @param  string|list<string>|null  $files
     * @param  list<string>  $args
     */
    public function compose(string $composeProject, string|array|null $files, array $args, ?string $cwd = null, ?callable $output = null, int $timeout = 1800, #[SensitiveParameter] ?string $input = null): ProcessResult
    {
        $files = array_values(array_filter((array) $files));
        $args = [...$this->composeBase($composeProject, $files, $cwd), ...$args];

        if ($files === [] && $cwd === null) {
            return $this->process->run($args, self::FILELESS_FOLDER, $timeout, $output, self::FILELESS_ENVIRONMENT, $input);
        }

        return $this->process->run($args, $cwd ?? dirname($files[0]), $timeout, $output, input: $input);
    }

    /**
     * Stop a compose project and remove its containers, networks and the
     * anonymous volumes of its containers (a `- /app/node_modules` in the
     * compose, or a VOLUME of the image). Each container gets a new
     * anonymous volume when it is created again, so the old ones would only
     * pile up: Docker marks them anonymous but not whose they were, so
     * afterwards nobody can tell them apart. The containers are found by the
     * label of their Compose project, so the ones of a service no longer in
     * the files, or only in the user's customization, are removed too.
     * Named volumes stay, unless $options holds `--volumes`.
     *
     * @param  string|list<string>|null  $files
     * @param  list<string>  $options  extra options for `docker compose down`
     *
     * @throws DockyardException when Docker does not answer in time
     */
    public function composeDown(string $composeProject, string|array|null $files, int $timeout, array $options = [], ?string $cwd = null, ?callable $output = null): ProcessResult
    {
        $listing = $this->process->query(ContainerListing::LIST_CONTAINERS, 15);

        if ($listing->failed()) {
            return $listing;
        }

        $ids = ContainerListing::containerIds($listing->output(), [$composeProject])[$composeProject];

        foreach (self::removeSteps($timeout, $ids) as $args) {
            $result = $this->run($args, $cwd, self::stepTimeout($timeout), $output);

            if ($result->failed() && ! DockerProcess::onlyMissingContainers($result)) {
                return $result;
            }
        }

        return $this->compose($composeProject, $files, self::downArguments($timeout, $options), $cwd, $output);
    }

    /**
     * How the containers $ids are removed with their anonymous volumes:
     * stopped first, because `docker rm --force` would kill them at once;
     * `--volumes` on `rm` removes only anonymous volumes. Nothing when there
     * are no containers.
     *
     * @param  list<string>  $ids
     * @return list<list<string>>
     */
    private static function removeSteps(int $timeout, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return [
            ['stop', '--timeout', (string) $timeout, ...$ids],
            ['rm', '--force', '--volumes', ...$ids],
        ];
    }

    /**
     * How long a step of removeSteps() may run: the $timeout its containers
     * get to stop plus a margin for Docker itself, and never less than the
     * two minutes any other docker command gets.
     */
    private static function stepTimeout(int $timeout): int
    {
        return max(120, $timeout + 90);
    }

    /**
     * The `docker compose down` that ends composeDown(): what is left are the
     * networks, and the named volumes when $options asks for them.
     *
     * @param  list<string>  $options
     * @return list<string>
     */
    private static function downArguments(int $timeout, array $options): array
    {
        return ['down', '--remove-orphans', '--timeout', (string) $timeout, ...$options];
    }

    /**
     * Run `docker compose` from this terminal (no timeout) and return its
     * exit code. Attached, the process gets the terminal itself; piped,
     * stdin and output go through this process.
     *
     * @param  list<string>  $files
     * @param  list<string>  $args
     */
    public function composeAttached(string $composeProject, array $files, array $args, string $cwd, TerminalMode $terminal): int
    {
        return $this->process->runInTerminal([...$this->composeBase($composeProject, $files, $cwd), ...$args], $cwd, $terminal);
    }

    /**
     * Run docker with $args (a `run`) from this terminal (no timeout) and
     * return its exit code, as composeAttached() does.
     *
     * @param  list<string>  $args
     */
    public function runAttached(array $args, string $cwd, TerminalMode $terminal): int
    {
        return $this->process->runInTerminal($args, $cwd, $terminal);
    }

    /**
     * @param  list<string>  $files
     * @return list<string>
     */
    private function composeBase(string $composeProject, array $files, ?string $cwd): array
    {
        $base = ['compose', '-p', $composeProject];

        if ($files !== []) {
            foreach ($files as $file) {
                $base = [...$base, '-f', $file];
            }

            $base = [...$base, '--project-directory', $cwd ?? dirname($files[0])];
        }

        return $base;
    }

    /**
     * Bring several compose projects down in parallel, the way
     * composeDown() does (used on app quit, where the time budget is short).
     * Each step runs for all of them before the next one. When Docker does
     * not answer, none of them is down.
     *
     * @param  list<string>  $composeProjects
     * @return array<string, bool> Compose project => succeeded
     */
    public function downMany(array $composeProjects, int $timeout = 5): array
    {
        if ($composeProjects === []) {
            return [];
        }

        try {
            $listing = $this->process->query(ContainerListing::LIST_CONTAINERS, 15);
        } catch (DockyardException) {
            return array_fill_keys($composeProjects, false);
        }

        if ($listing->failed()) {
            return array_fill_keys($composeProjects, false);
        }

        $ids = ContainerListing::containerIds($listing->output(), $composeProjects);
        $stop = [];
        $remove = [];

        foreach ($ids as $composeProject => $containers) {
            if ($containers !== []) {
                [$stop[$composeProject], $remove[$composeProject]] = self::removeSteps($timeout, $containers);
            }
        }

        // `+` and not array_merge(): a Compose project named with digits would lose its key.
        $succeeded = $this->process->runInParallel($stop, missingIsDone: true) + array_fill_keys($composeProjects, true);
        $succeeded = $this->process->runInParallel(array_intersect_key($remove, array_filter($succeeded)), missingIsDone: true) + $succeeded;

        $down = [];

        foreach (array_keys(array_filter($succeeded)) as $composeProject) {
            $down[$composeProject] = ['compose', '-p', (string) $composeProject, ...self::downArguments($timeout, [])];
        }

        return $this->process->runInParallel($down, cwd: self::FILELESS_FOLDER, env: self::FILELESS_ENVIRONMENT) + $succeeded;
    }

    /**
     * Stream container lifecycle events, one line each, until the process is
     * signalled. It exits on its own when the Docker daemon goes away.
     */
    public function events(): InvokedProcess
    {
        $filters = collect(['create', 'start', 'die', 'destroy', 'pause', 'unpause', 'rename'])
            ->flatMap(fn (string $event) => ['--filter', "event={$event}"])
            ->all();

        return $this->process->start(['events', '--filter', 'type=container', ...$filters, '--format', '{{.Action}}']);
    }

    /**
     * Whether the Docker daemon answers, not just whether the CLI exists. In
     * the windows, as the kept status says.
     */
    public function available(): bool
    {
        if ($this->listing->readsPublishedStatus()) {
            return $this->listing->status()['available'];
        }

        try {
            return $this->process->query(['version', '--format', '{{.Server.Version}}'], 10)->successful();
        } catch (DockyardException) {
            return false;
        }
    }

    /**
     * Wait until Docker answers, $timeout seconds at most, asking every
     * two seconds. True once it answers.
     */
    public function waitUntilAvailable(int $timeout): bool
    {
        $deadline = now()->addSeconds($timeout);

        while (! $this->available()) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                return false;
            }

            Sleep::for(2)->seconds();
        }

        return true;
    }

    /**
     * Refuse to go on when Docker does not answer, with what the runtime in
     * use says to do about it, before anything is started.
     *
     * @throws DockyardException
     */
    public function ensureAvailable(): void
    {
        if (! $this->available()) {
            throw new DockyardException($this->process->runtime()?->notAnswering() ?? ExternalDocker::userDockerNotAnswering());
        }
    }

    /**
     * Whether the docker CLI has the plugin $name (`compose`, `buildx`).
     */
    public function hasPlugin(string $name): bool
    {
        return $this->pluginVersion($name) !== false;
    }

    /**
     * The version of the docker CLI plugin $name (`compose`, `buildx`):
     * false when the plugin is missing, null when it does not say one
     * Dockyard can read.
     */
    public function pluginVersion(string $name): string|false|null
    {
        try {
            $result = $this->process->query([$name, 'version'], 10);
        } catch (DockyardException) {
            return false;
        }

        if ($result->failed()) {
            return false;
        }

        return preg_match('/\bv?(\d+\.\d+\.\d+)/', $result->output(), $matches) === 1 ? $matches[1] : null;
    }

    /**
     * What `docker info` says about the engine (NCPU, MemTotal…).
     *
     * @return array<string, mixed>
     *
     * @throws DockyardException when Docker does not answer
     */
    public function engineInfo(): array
    {
        $info = json_decode(trim($this->process->queryOrFail(['info', '--format', '{{json .}}'], 15)->output()), true);

        return is_array($info) ? $info : [];
    }

    /**
     * Names of every Docker volume.
     *
     * @return list<string>
     *
     * @throws DockyardException when Docker does not answer
     */
    public function volumes(): array
    {
        return $this->volumeNames([]);
    }

    /**
     * Volumes created by a Compose project (named and anonymous).
     *
     * @return list<string>
     *
     * @throws DockyardException when Docker does not answer
     */
    public function volumesOf(string $composeProject): array
    {
        return $this->volumeNames(['--filter', "label=com.docker.compose.project={$composeProject}"]);
    }

    /**
     * Every Docker volume with the labels Dockyard reads to tell its own:
     * `com.docker.compose.project` and ComposeOverride::GENERATED_VOLUME. A
     * label the volume does not have is left out.
     *
     * @return array<string, array<string, string>> the labels of each volume, by its name
     *
     * @throws DockyardException when Docker does not answer
     */
    public function volumesWithLabels(): array
    {
        return ContainerListing::volumes($this->process->queryOrFail(ContainerListing::LIST_VOLUMES, 15)->output());
    }

    /**
     * @param  list<string>  $filters  `--filter` options of `docker volume ls`
     * @return list<string>
     */
    private function volumeNames(array $filters): array
    {
        $result = $this->process->queryOrFail(['volume', 'ls', '--quiet', ...$filters], 15);

        return array_values(array_filter(array_map('trim', explode("\n", $result->output()))));
    }

    /**
     * Whether $network exists. A network that is missing and Docker not
     * answering both read as `false`, but a timeout throws.
     *
     * @throws DockyardException when Docker does not answer in time
     */
    public function networkExists(string $network): bool
    {
        return $this->process->query(['network', 'inspect', $network], 15)->successful();
    }

    /**
     * Whether the image $image is on this Docker already, so running it
     * pulls and builds nothing.
     */
    public function imageExists(string $image): bool
    {
        return $this->process->query(['image', 'inspect', '--format', '{{.Id}}', $image], 15)->successful();
    }

    /**
     * The command (CMD) the image $image runs by default; empty when it has
     * none or is not here.
     *
     * @return list<string>
     */
    public function imageCommand(string $image): array
    {
        $result = $this->process->query(['image', 'inspect', '--format', '{{json .Config.Cmd}}', $image], 15);
        $command = $result->successful() ? json_decode(trim($result->output()), true) : null;

        return is_array($command) ? array_values(array_map(strval(...), array_filter($command, is_scalar(...)))) : [];
    }

    /**
     * Pull $image, writing docker's progress to $output.
     *
     * @param  (callable(string): void)|null  $output
     *
     * @throws DockyardException when it cannot be pulled
     */
    public function pull(string $image, ?callable $output = null): void
    {
        $this->runOrFail(['pull', $image], new Message('Could not pull the image :image', ['image' => $image]), timeout: 1800, output: $output);
    }

    public function ensureNetwork(string $network): void
    {
        if (! $this->networkExists($network)) {
            $this->runOrFail(['network', 'create', '--label', 'dev.dockyard.managed=true', $network], new Message('Could not create the [:network] network', ['network' => $network]));
        }
    }

    /**
     * The state of the Compose project $composeProject from its containers,
     * or unknown when Docker does not answer. Like containersByComposeProject(),
     * it reuses the list until forgetCache().
     *
     * @param  list<string>  $stoppedByUser  the services the user stopped by hand
     */
    public function statusOf(string $composeProject, array $stoppedByUser = []): ContainerStatus
    {
        $status = $this->listing->status();

        if (! $status['available']) {
            return ContainerStatus::unknown();
        }

        return ContainerStatus::summarize($status['containers'][$composeProject] ?? [], $stoppedByUser);
    }

    /**
     * All compose-managed containers, grouped by compose project, or none
     * when Docker does not answer: for showing what runs, not for deciding
     * whether a name is free (containersByComposeProjectOrFail()). Later
     * calls reuse the list until forgetCache() or
     * freshContainersByComposeProject().
     *
     * @return array<string, list<Container>>
     */
    public function containersByComposeProject(): array
    {
        return $this->listing->status()['containers'];
    }

    /**
     * Like freshContainersByComposeProject(), but it throws rather than
     * answer "none" when Docker does not answer.
     *
     * @return array<string, list<Container>>
     *
     * @throws DockyardException when Docker does not answer
     */
    public function containersByComposeProjectOrFail(): array
    {
        return $this->listing->freshOrFail();
    }

    /**
     * Start listing the compose-managed containers without waiting for
     * Docker; containersFromListing() reads what it prints. For a loop that
     * must not stall while Docker hangs.
     *
     * @throws DockyardException when there is no docker CLI
     */
    public function startListingContainers(): InvokedProcess
    {
        return $this->process->start(ContainerListing::LIST_CONTAINERS, HomeDirectory::user());
    }

    /**
     * Start deleting the build cache nothing has used for $days days,
     * without waiting for it. It is the cache of the engine's own builder,
     * whatever BUILDX_BUILDER says, and of everything built on this Docker.
     *
     * @throws DockyardException when there is no docker CLI
     */
    public function startPruningBuildCache(int $days): InvokedProcess
    {
        return $this->process->start(['buildx', 'prune', '--builder', 'default', '--force', '--filter', 'until='.($days * 24).'h'], HomeDirectory::user());
    }

    /**
     * The containers in the output of a listing, grouped by Compose
     * project.
     *
     * @return array<string, list<Container>>
     */
    public function containersFromListing(string $output): array
    {
        return ContainerListing::containers($output);
    }

    /**
     * Like containersByComposeProject(), but asks Docker again, in the
     * windows too.
     *
     * @return array<string, list<Container>>
     */
    public function freshContainersByComposeProject(): array
    {
        return $this->listing->fresh();
    }

    /**
     * The Compose projects that are running, asking Docker again, or none
     * when Docker does not answer. One whose container keeps restarting
     * counts: nobody stopped it. Names are strings even when they look like
     * numbers ("2024").
     *
     * @return list<string>
     */
    public function runningComposeProjects(): array
    {
        return array_map(strval(...), array_keys(array_filter(
            $this->freshContainersByComposeProject(),
            fn (array $containers) => array_any($containers, self::isStarted(...)),
        )));
    }

    /**
     * The services of the Compose project $composeProject with a running
     * container, asking Docker again, or none when Docker does not answer.
     *
     * @return list<string>
     */
    public function runningServices(string $composeProject): array
    {
        $containers = $this->freshContainersByComposeProject()[$composeProject] ?? [];

        return self::servicesOf(array_filter($containers, self::isRunning(...)));
    }

    /**
     * Like runningServices(), with the services whose container keeps
     * restarting: something started them, and nobody stopped them since.
     *
     * @return list<string>
     */
    public function startedServices(string $composeProject): array
    {
        $containers = $this->freshContainersByComposeProject()[$composeProject] ?? [];

        return self::servicesOf(array_filter($containers, self::isStarted(...)));
    }

    /**
     * The services of the Compose project $composeProject with a container,
     * running or not, asking Docker again.
     *
     * @return list<string>
     *
     * @throws DockyardException when Docker does not answer
     */
    public function servicesWithContainers(string $composeProject): array
    {
        return self::servicesOf($this->containersByComposeProjectOrFail()[$composeProject] ?? []);
    }

    /**
     * @param  array<Container>  $containers
     * @return list<string>
     */
    private static function servicesOf(array $containers): array
    {
        return array_values(array_unique(array_filter(array_column($containers, 'service'), is_string(...))));
    }

    /**
     * @param  Container  $container
     */
    private static function isRunning(array $container): bool
    {
        return $container['state'] === 'running';
    }

    /**
     * @param  Container  $container
     */
    private static function isStarted(array $container): bool
    {
        return ! ContainerStatus::isStopped($container);
    }

    /**
     * Make the next containersByComposeProject() work out the status again.
     */
    public function forgetCache(): void
    {
        $this->listing->forget();
    }
}
