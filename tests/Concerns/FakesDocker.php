<?php

namespace Tests\Concerns;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Docker\SharedDockerStatus;
use App\Dockyard\Dockyard;
use App\Dockyard\Projects\SiteChecks;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Message;
use App\Models\Addon;
use Closure;
use Illuminate\Foundation\Application;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\FakeProcessDescription;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * Docker as the tests see it: the process fakes for `docker` and `colima`, the
 * status the supervisor publishes and the assertions on the compose calls.
 */
trait FakesDocker
{
    /**
     * Lock of the Docker status a test published (publishDockerStatus()),
     * held as the supervisor holds it.
     */
    private ?FileLock $dockerStatusLock = null;

    /**
     * What fakeDatabaseServer() was asked to run, in order.
     *
     * @var list<string>
     */
    protected array $databaseStatements = [];

    /**
     * Replace every process fake: `docker ps` lists $containers and each
     * pattern in $results answers its processes, first match first; any other
     * docker or colima command succeeds with no output. Any other program
     * fails the test unless $results names it. Containers are given per
     * Compose project and service, with their state:
     * `['shop' => ['web' => 'running']]`.
     *
     * @param  array<array-key, array<string, string>>  $containers
     * @param  array<string, mixed>  $results
     */
    protected function fakeDocker(array $containers = [], array $results = []): void
    {
        $this->resetProcessFakes();

        Process::fake($results + [
            $this->dockerCommand("'ps' '-a'*") => Process::result($this->dockerPsOutput($containers)),
            $this->dockerCommand() => Process::result(),
            $this->colimaCommand() => Process::result(),
        ]);
    }

    /**
     * Fake the running container of a database add-on. Its server has the
     * users and databases of $existing, the add-on's own user unless told
     * otherwise, and accepts every statement; $answer gives another result
     * for the ones it wants. Each statement it runs goes to
     * $this->databaseStatements, without the password that comes before it.
     *
     * @param  list<string>|null  $existing
     * @param  (Closure(string): mixed)|null  $answer
     */
    protected function fakeDatabaseServer(Addon $addon, ?array $existing = null, ?Closure $answer = null): void
    {
        $existing ??= [$addon->credentials['username']];
        $this->databaseStatements = [];

        $this->fakeDocker([$addon->composeProjectName() => [$addon->type->value => 'running']], [
            $this->dockerCommand("*'exec' '-T'*") => function (PendingProcess $process) use ($existing, $answer): mixed {
                $statement = trim(explode("\n", (string) $process->input, 2)[1]);
                $this->databaseStatements[] = $statement;
                $count = array_any($existing, fn (string $name): bool => str_contains($statement, "= '{$name}'")) ? 1 : 0;

                return ($answer === null ? null : $answer($statement)) ?? Process::result(str_starts_with($statement, 'SELECT count') ? "{$count}\n" : '');
            },
        ]);
    }

    /**
     * Pattern of the docker commands whose arguments match $arguments, as
     * fakeDocker() and the process assertions take it: `"'ps' '-a'*"`.
     */
    protected function dockerCommand(string $arguments = '*'): string
    {
        return "'{$this->dockerBinary}' {$arguments}";
    }

    /**
     * Pattern of the colima commands whose arguments match $arguments.
     */
    protected function colimaCommand(string $arguments = '*'): string
    {
        return "'{$this->colimaBinary}' {$arguments}";
    }

    /**
     * Colima, which says the Dockyard machine is in $status (none: it has no
     * machine), and Docker, answering as fakeDocker() does unless $results
     * says otherwise.
     *
     * @param  array<string, mixed>  $results
     */
    protected function fakeColimaAndDocker(?string $status = null, array $results = []): void
    {
        $this->fakeDocker(results: $results + $this->colimaMachine($status, memory: 6));
    }

    /**
     * Process results, for fakeDocker(), of `colima list`: the Dockyard
     * machine in $status ('Running', 'Stopped'), with 4 CPUs, $memory GB
     * and a 100 GB disk, or no machine when $status is null.
     *
     * @return array<string, mixed>
     */
    protected function colimaMachine(?string $status = null, int $memory = 4): array
    {
        $machine = $status === null ? '' : json_encode([
            'name' => 'dockyard', 'status' => $status, 'arch' => 'aarch64', 'cpus' => 4,
            'memory' => $memory * 1024 ** 3, 'disk' => 100 * 1024 ** 3, 'runtime' => 'docker',
        ])."\n";

        return [$this->colimaCommand("'list' '--json'*") => Process::result($machine)];
    }

    /**
     * Process result, for fakeDocker(), of a command that runs past its
     * timeout: the process facade throws, as it does for a real one.
     */
    protected function timesOut(): Closure
    {
        return function (PendingProcess $process): never {
            $symfony = new SymfonyProcess((array) $process->command);
            $symfony->setTimeout((float) $process->timeout);

            throw new ProcessTimedOutException(new SymfonyProcessTimedOutException($symfony, SymfonyProcessTimedOutException::TYPE_GENERAL), Process::result());
        };
    }

    /**
     * Process result, for fakeDocker(), of a command started in the
     * background that runs past its timeout: start() returns and wait()
     * throws, as it does for a real one.
     */
    protected function timesOutWhileWaiting(): Closure
    {
        return fn (PendingProcess $process): FakeProcessDescription => new class((array) $process->command, (float) $process->timeout) extends FakeProcessDescription
        {
            /** Laravel asks for the result once when the process starts, to record it, and again in wait(). */
            private bool $started = false;

            /** @param  list<string>  $command */
            public function __construct(private readonly array $command, private readonly float $timeout) {}

            public function toProcessResult(string $command)
            {
                if (! $this->started) {
                    $this->started = true;

                    return parent::toProcessResult($command);
                }

                $symfony = new SymfonyProcess($this->command);
                $symfony->setTimeout($this->timeout);

                throw new ProcessTimedOutException(new SymfonyProcessTimedOutException($symfony, SymfonyProcessTimedOutException::TYPE_GENERAL), Process::result());
            }
        };
    }

    /**
     * Assert that colima ran with $arguments right after its binary.
     *
     * @param  non-empty-list<string>  $arguments
     */
    protected function assertColimaRan(array $arguments): void
    {
        Process::assertRan(fn (PendingProcess $process): bool => $this->isColimaRun($process, $arguments));
    }

    /**
     * Assert that colima never ran with $arguments right after its binary.
     *
     * @param  non-empty-list<string>  $arguments
     */
    protected function assertColimaDidntRun(array $arguments): void
    {
        Process::assertDidntRun(fn (PendingProcess $process): bool => $this->isColimaRun($process, $arguments));
    }

    /**
     * Assert that colima started the Dockyard machine with $resources and
     * shares $folders with it, writable.
     *
     * @param  list<string>  $folders
     */
    protected function assertMachineStartedWith(Resources $resources, array $folders = []): void
    {
        Process::assertRan(function (PendingProcess $process) use ($resources, $folders): bool {
            $command = (array) $process->command;
            $mounts = array_map(fn (string $folder): string => "{$folder}:w", $folders);

            return $this->isColimaRun($process, ['start', 'dockyard'])
                && array_slice($command, 7, 6) === ['--cpus', (string) $resources->cpus, '--memory', (string) $resources->memory, '--disk', (string) $resources->disk]
                && array_diff($mounts, $command) === [];
        });
    }

    /**
     * Whether $process runs colima with $arguments right after its binary.
     *
     * @param  non-empty-list<string>  $arguments
     */
    protected function isColimaRun(PendingProcess $process, array $arguments): bool
    {
        $command = (array) $process->command;

        return ($command[0] ?? null) === $this->colimaBinary && array_slice($command, 1, count($arguments)) === $arguments;
    }

    /**
     * Resolve Docker as the app's windows do: it answers from the status
     * the supervisor publishes (publishDockerStatus()) while it is current.
     * The app's own factory builds it, asked by an application that is not
     * running in the console, so it keeps every other argument it gives.
     */
    protected function readDockerStatusAsTheWindows(): void
    {
        $factory = $this->app->getBindings()[Docker::class]['concrete'];

        /** @var Application&MockInterface $window */
        $window = Mockery::mock($this->app);
        $window->shouldReceive('runningInConsole')->andReturnFalse();

        $this->app->singleton(Docker::class, fn () => $factory($window, []));
    }

    /**
     * Publish what Docker runs as the supervisor does, and keep the status
     * current until the test ends. Containers as in fakeDocker().
     *
     * @param  array<array-key, array<string, string>>  $containers
     */
    protected function publishDockerStatus(array $containers = [], bool $available = true): void
    {
        $shared = app(SharedDockerStatus::class);
        $this->dockerStatusLock ??= $shared->hold() ?? throw new RuntimeException('The Docker status lock is already held.');

        $shared->publish($available, app(Docker::class)->containersFromListing($this->dockerPsOutput($containers)));
    }

    /**
     * Publish the checks of the sites as the supervisor does, and keep them
     * current until the test ends: what each site's check found, by slug,
     * and the sites that could not be checked.
     *
     * @param  array<string, array{reachable: bool, status: int|null, error: Message|null}>  $probes
     * @param  list<string>  $failed
     */
    protected function recordSiteChecks(array $probes, array $failed = []): void
    {
        $this->dockerStatusLock ??= app(SharedDockerStatus::class)->hold() ?? throw new RuntimeException('The Docker status lock is already held.');

        app(SiteChecks::class)->record($probes, $failed);
    }

    /**
     * Process results, for fakeDocker(), of `dockyard:probe`, the child the
     * supervisor starts to check the sites: it prints $probes, what each
     * site's check found by slug, or what the closure returns when it runs.
     * Without them, every site it is given answers.
     *
     * @param  array<string, array<string, mixed>>|(Closure(): array<string, array<string, mixed>>)|null  $probes
     * @return array<string, mixed>
     */
    protected function siteProbeResults(array|Closure|null $probes = null): array
    {
        return ["*'dockyard:probe'*" => function (PendingProcess $process) use ($probes) {
            $command = (array) $process->command;
            $slugs = array_slice($command, (int) array_search('--', $command, true) + 1);

            return Process::result(json_encode((object) (value($probes) ?? array_fill_keys($slugs, ['reachable' => true, 'status' => 200, 'error' => null]))));
        }];
    }

    /**
     * Assert how many times the running router's Caddy was reloaded in place.
     */
    protected function assertCaddyReloaded(int $times): void
    {
        Process::assertRanTimes(
            fn (PendingProcess $process): bool => is_array($process->command) && array_slice($process->command, 1, 4) === ['exec', 'dockyard-caddy', 'caddy', 'reload'],
            $times,
        );
    }

    /**
     * Assert that `docker compose` ran for $composeProject with exactly these
     * arguments after the compose base. $files, when given, are the `-f`
     * files in order (an empty list: none); $directory is the
     * `--project-directory`.
     *
     * @param  list<string>|null  $files
     * @param  list<string>  $args
     */
    protected function assertComposeRan(string $composeProject, array $args, ?array $files = null, ?string $directory = null): void
    {
        Process::assertRan(function (PendingProcess $process) use ($composeProject, $args, $files, $directory): bool {
            $compose = $this->composeCall($process);

            return $compose !== null
                && $compose['composeProject'] === $composeProject
                && $compose['args'] === $args
                && ($files === null || $compose['files'] === $files)
                && ($directory === null || $compose['directory'] === $directory);
        });
    }

    /**
     * Assert that no `docker compose` ran for $composeProject, or none whose
     * arguments start with $subcommand when it is given.
     */
    protected function assertComposeDidntRun(string $composeProject, ?string $subcommand = null): void
    {
        Process::assertDidntRun(function (PendingProcess $process) use ($composeProject, $subcommand): bool {
            $compose = $this->composeCall($process);

            return $compose !== null
                && $compose['composeProject'] === $composeProject
                && ($subcommand === null || ($compose['args'][0] ?? null) === $subcommand);
        });
    }

    /**
     * Split a `docker compose` command into its parts, or null when the
     * process is something else.
     *
     * @return array{composeProject: string, files: list<string>, directory: ?string, args: list<string>}|null
     */
    private function composeCall(PendingProcess $process): ?array
    {
        $command = $process->command;

        if (! is_array($command) || ($command[1] ?? null) !== 'compose' || ($command[2] ?? null) !== '-p') {
            return null;
        }

        $files = [];
        $directory = null;
        $position = 4;

        while (($command[$position] ?? null) === '-f') {
            $files[] = $command[$position + 1];
            $position += 2;
        }

        if (($command[$position] ?? null) === '--project-directory') {
            $directory = $command[$position + 1];
            $position += 2;
        }

        return [
            'composeProject' => $command[3],
            'files' => $files,
            'directory' => $directory,
            'args' => array_values(array_slice($command, $position)),
        ];
    }

    /**
     * Output of `docker volume ls` for $volumes, given by name with their
     * labels: `['shop_data' => ['com.docker.compose.project' => 'shop']]`.
     * Only the labels Dockyard asks for are printed, empty when missing.
     *
     * @param  array<string, array<string, string>>  $volumes
     */
    protected function dockerVolumeLsOutput(array $volumes): string
    {
        $rows = [];

        foreach ($volumes as $name => $labels) {
            $rows[] = json_encode([
                'Name' => $name,
                'ComposeProject' => $labels['com.docker.compose.project'] ?? '',
                'Generated' => $labels['dev.dockyard.generated'] ?? '',
            ]);
        }

        return implode("\n", $rows);
    }

    /**
     * The JSON lines the container listing (`docker ps -a`) prints. The router's
     * containers have fixed names (`dockyard-caddy`); the rest follow
     * Compose's `<Compose project>-<service>-1`.
     *
     * @param  array<array-key, array<string, string>>  $containers
     */
    private function dockerPsOutput(array $containers): string
    {
        $rows = [];

        foreach ($containers as $composeProject => $services) {
            foreach ($services as $service => $state) {
                $rows[] = json_encode([
                    'ID' => (string) (count($rows) + 1),
                    'Names' => $composeProject === 'dockyard' ? "dockyard-{$service}" : "{$composeProject}-{$service}-1",
                    'State' => $state,
                    'ComposeProject' => (string) $composeProject,
                    'ComposeService' => $service,
                ]);
            }
        }

        return implode('
', $rows);
    }
}
