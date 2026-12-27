<?php

namespace App\Dockyard\Docker;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\ContainerRuntime;
use App\Dockyard\Support\BinaryFinder;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\ProgressWriter;
use App\Dockyard\Support\TerminalMode;
use Closure;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use SensitiveParameter;

/**
 * The docker CLI as a process: which binary, with which environment and for
 * how long. Desktop apps don't inherit the user's shell PATH, so the binary
 * is located explicitly and common bin directories are prepended to PATH
 * (compose plugins and credential helpers need them).
 *
 * Which Docker it reaches is the container runtime's choice (the user's,
 * or the Dockyard machine's socket), asked on every command: the mode can
 * change while the supervisor runs.
 */
class DockerProcess
{
    /**
     * Variables docker and Compose may see from the environment of the
     * app. Compose reads a project's `${VARS}` from the environment before
     * the project's `.env`, so anything else (Dockyard's own `.env`,
     * NATIVEPHP_SECRET) would reach the user's containers.
     */
    private const ALLOWED_VARIABLES = [
        'PATH', 'HOME', 'USER', 'LOGNAME', 'TMPDIR', 'LANG', 'TERM', 'COLORTERM', 'SSH_AUTH_SOCK', 'XDG_RUNTIME_DIR',
    ];

    private const ALLOWED_PREFIXES = ['DOCKER_', 'COMPOSE_', 'BUILDKIT_', 'BUILDX_', 'LC_'];

    private ?string $resolved = null;

    /**
     * @param  list<string>  $searchPaths
     * @param  (Closure(): ContainerRuntime)|null  $runtime  the container runtime in use; none reaches the user's Docker
     */
    public function __construct(
        private readonly ?string $binary,
        private readonly array $searchPaths,
        private readonly ?Closure $runtime = null,
    ) {}

    /**
     * Path of the docker CLI: DOCKYARD_DOCKER_BINARY when set, else the
     * first `docker` found in the search paths and then in PATH.
     *
     * @throws DockyardException when there is none
     */
    public function binary(): string
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        if ($this->binary) {
            return $this->resolved = $this->binary;
        }

        return $this->resolved = BinaryFinder::find('docker', $this->searchPaths, withPath: true)
            ?? throw new DockyardException('The docker CLI was not found. Install Docker Desktop, OrbStack or Colima, or set DOCKYARD_DOCKER_BINARY.');
    }

    /**
     * Whether there is a docker CLI that can run, configured or found.
     */
    public function isInstalled(): bool
    {
        try {
            return is_executable($this->binary());
        } catch (DockyardException) {
            return false;
        }
    }

    /**
     * The container runtime in use, or none for the user's Docker.
     */
    public function runtime(): ?ContainerRuntime
    {
        return $this->runtime === null ? null : ($this->runtime)();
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
        return [...$this->terminalEnv(), 'COMPOSE_ANSI' => 'never', 'COMPOSE_PROGRESS' => 'plain'];
    }

    /**
     * Like env(), for output that goes to the user's terminal: Compose keeps
     * its colors and progress (or follows the user's own COMPOSE_ANSI).
     *
     * @return array<string, string|false>
     */
    public function terminalEnv(): array
    {
        $userPath = array_filter(explode(PATH_SEPARATOR, (string) getenv('PATH')));
        $path = implode(PATH_SEPARATOR, array_unique([...$this->searchPaths, ...$userPath]));

        $inherited = array_keys([...getenv(), ...array_filter($_ENV, is_string(...))]);
        $notAllowed = array_values(array_filter($inherited, fn (string $name) => ! self::allows($name)));
        $removed = array_fill_keys($notAllowed, false);

        return [...$removed, ...array_filter([
            'PATH' => $path,
            'HOME' => HomeDirectory::user(),
        ]), ...$this->runtime()?->dockerEnvironment() ?? []];
    }

    private static function allows(string $name): bool
    {
        if (in_array($name, self::ALLOWED_VARIABLES, true)) {
            return true;
        }

        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run docker with $args, from the user's home unless $cwd is given. A
     * command that fails does not throw (check the result); one that runs
     * past $timeout seconds does. $env is laid over env(), and $input goes
     * to its standard input.
     *
     * @param  list<string>  $args
     * @param  array<string, string|false>  $env
     *
     * @throws DockyardException when it times out
     */
    public function run(array $args, ?string $cwd = null, int $timeout = 120, ?callable $output = null, array $env = [], #[SensitiveParameter] ?string $input = null): ProcessResult
    {
        try {
            return $this->process($args, $cwd, $timeout, $output, $env, $input);
        } catch (ProcessTimedOutException) {
            throw DockyardException::timedOut('docker '.implode(' ', $args), $timeout);
        }
    }

    /**
     * @param  list<string>  $args
     * @param  array<string, string|false>  $env
     *
     * @throws ProcessTimedOutException
     */
    private function process(array $args, ?string $cwd, int $timeout, ?callable $output = null, array $env = [], #[SensitiveParameter] ?string $input = null): ProcessResult
    {
        return Process::path($cwd ?? HomeDirectory::user())
            ->env([...$this->env(), ...$env])
            ->timeout($timeout)
            ->input($input)
            ->run([$this->binary(), ...$args], ProgressWriter::forProcess($output));
    }

    /**
     * Run a read-only query, retrying once if it times out. The timeout is
     * measured on the wall clock, so a process frozen while the Mac sleeps
     * "times out" on wake; the retry then answers right away. Any other
     * problem, such as a missing docker CLI, is not retried. Never use it
     * for commands that are not safe to run twice.
     *
     * @param  list<string>  $args
     *
     * @throws DockyardException when the retry times out too
     */
    public function query(array $args, int $timeout): ProcessResult
    {
        try {
            return $this->process($args, null, $timeout);
        } catch (ProcessTimedOutException) {
            return $this->run($args, timeout: $timeout);
        }
    }

    /**
     * Like query(), but a failed command throws: for questions whose answer
     * would be wrong, not just empty, when Docker does not answer.
     *
     * @param  list<string>  $args
     *
     * @throws DockyardException when Docker does not answer
     */
    public function queryOrFail(array $args, int $timeout): ProcessResult
    {
        $result = $this->query($args, $timeout);

        if ($result->failed()) {
            throw DockyardException::commandFailed('Docker did not answer', $result);
        }

        return $result;
    }

    /**
     * Run docker once for each key of $commands, all at the same time. A
     * command that runs past its timeout did not succeed, and the others
     * are still waited for. With $missingIsDone, a command that failed only
     * because some containers no longer exist succeeded too. They run from
     * $cwd when given, with $env laid over env().
     *
     * @param  array<string, list<string>>  $commands  key => docker arguments
     * @param  array<string, string|false>  $env
     * @return array<string, bool> key => succeeded
     */
    public function runInParallel(array $commands, bool $missingIsDone = false, ?string $cwd = null, array $env = []): array
    {
        if ($commands === []) {
            return [];
        }

        $binary = $this->binary();
        $env = [...$this->env(), ...$env];
        $started = [];
        $succeeded = array_map(fn (): bool => false, $commands);

        foreach ($commands as $key => $args) {
            $process = $cwd === null ? Process::env($env) : Process::path($cwd)->env($env);
            $started[$key] = $process->timeout(60)->start([$binary, ...$args]);
        }

        foreach ($started as $key => $process) {
            try {
                $result = $process->wait();
                $succeeded[$key] = $result->successful() || ($missingIsDone && self::onlyMissingContainers($result));
            } catch (ProcessTimedOutException) {
                // Laravel has already killed it; it counts as not succeeded.
            }
        }

        return $succeeded;
    }

    /**
     * Whether $result failed only because some containers no longer exist:
     * they went away between a listing and the command, so for that command
     * they are already done.
     */
    public static function onlyMissingContainers(ProcessResult $result): bool
    {
        $errors = array_filter(array_map(trim(...), explode("\n", $result->errorOutput())));

        return $errors !== [] && array_all($errors, fn (string $error): bool => str_contains($error, 'No such container'));
    }

    /**
     * Start docker with $args without waiting for it, with no timeout, from
     * $cwd when given.
     *
     * @param  list<string>  $args
     *
     * @throws DockyardException when there is no docker CLI
     */
    public function start(array $args, ?string $cwd = null): InvokedProcess
    {
        $process = $cwd === null ? Process::env($this->env()) : Process::path($cwd)->env($this->env());

        return $process->forever()->start([$this->binary(), ...$args]);
    }

    /**
     * Run docker with $args from this terminal (no timeout) and return its
     * exit code. With a pseudo-terminal, the process gets this terminal
     * itself (when there is one); otherwise its output goes through this
     * process, and so does stdin when the mode reads input.
     *
     * @param  list<string>  $args
     */
    public function runInTerminal(array $args, string $cwd, TerminalMode $terminal): int
    {
        $command = [$this->binary(), ...$args];
        $process = Process::path($cwd)->forever();

        if ($terminal === TerminalMode::Attached || ($terminal === TerminalMode::TtyOnly && stream_isatty(STDOUT))) {
            $result = $process->env($this->terminalEnv())->tty()->run($command);
        } else {
            $forward = fn (string $type, string $line) => fwrite($type === 'err' ? STDERR : STDOUT, $line);
            $process = $process->env($terminal->hasTty() ? $this->terminalEnv() : $this->env());
            $result = ($terminal->readsInput() ? $process->input(STDIN) : $process)->run($command, $forward);
        }

        return $result->exitCode() ?? 1;
    }
}
