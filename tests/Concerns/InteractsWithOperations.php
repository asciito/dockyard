<?php

namespace Tests\Concerns;

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use ArrayObject;
use Closure;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Operations a test leaves in progress, with the lock their process would
 * hold, and the assertions on the operations a test launches.
 */
trait InteractsWithOperations
{
    /**
     * Locks of the operations a test left in progress (startOperation()),
     * held as their process would hold them.
     *
     * @var array<string, FileLock>
     */
    private array $operationLocks = [];

    /**
     * Leave $key recorded as an operation in progress, with its log begun
     * and its lock held as its process would hold it, until the test ends or
     * calls endOperationProcess(). It leaves what Operations::dispatch()
     * leaves once the process takes its lock.
     */
    protected function startOperation(OperationKey $key, OperationLabel $label = OperationLabel::Starting, ?string $target = null): void
    {
        $paths = app(Paths::class);
        $state = OperationState::started($label, getmypid() ?: null, target: $target);

        $paths->ensure();
        PrivateFile::put($paths->log($key->fileName()), '['.now()->format('H:i:s')."] {$label->value}\n");
        JsonFile::write($paths->operation($key->fileName()), $state->toArray());
        $lock = FileLock::acquire($paths->operationLock($key->fileName()))
            ?? throw new RuntimeException("The lock of [{$key}] is already held.");
        $lock->write((string) $state->pid);
        $this->operationLocks[$key->value()] = $lock;
    }

    /**
     * Let the process of an operation started with startOperation() end
     * without reporting, as if it had been killed.
     */
    protected function endOperationProcess(OperationKey $key): void
    {
        ($this->operationLocks[$key->value()] ?? null)?->release();
        unset($this->operationLocks[$key->value()]);
    }

    /**
     * Leave $key finished as its process leaves it: started, finished with
     * $successful, $message and $warnings, and its process ended.
     *
     * @param  list<Message>  $warnings
     */
    protected function finishedOperation(OperationKey $key, bool $successful, ?Message $message = null, array $warnings = [], OperationLabel $label = OperationLabel::Starting, ?string $target = null): void
    {
        $this->startOperation($key, $label, $target);
        app(Operations::class)->finish($key, $successful, $message, $warnings);
        $this->endOperationProcess($key);
    }

    /**
     * Leave $key in progress, as startOperation() does, and expect its
     * process to be ended once: as the cancel does, which then finds the
     * lock free.
     */
    protected function cancellableOperation(OperationKey $key, OperationLabel $label = OperationLabel::Starting): void
    {
        $this->startOperation($key, $label);
        $this->host->shouldReceive('terminate')->once()->with(getmypid())->andReturnUsing(fn () => $this->endOperationProcess($key));
    }

    /**
     * Assert that Operations::dispatch() launched $key with exactly the
     * artisan $command (name and arguments, without `--operation`) and its
     * log.
     *
     * @param  non-empty-list<string>  $command
     */
    protected function assertOperationLaunched(OperationKey $key, array $command): void
    {
        Process::assertRan(fn (PendingProcess $process): bool => $this->isOperationLaunch($process, $key, $command));
    }

    /**
     * Assert that Operations::dispatch() did not launch $key, with any
     * command, or launched no operation at all when $key is null.
     */
    protected function assertOperationNotLaunched(?OperationKey $key = null): void
    {
        Process::assertDidntRun(fn (PendingProcess $process): bool => $this->isOperationLaunch($process, $key));
    }

    /**
     * Whether $process is the background process Operations::dispatch()
     * launches for $key (any key when null), running exactly the artisan
     * $command when it is given.
     *
     * @param  non-empty-list<string>|null  $command
     */
    protected function isOperationLaunch(PendingProcess $process, ?OperationKey $key = null, ?array $command = null): bool
    {
        $launched = $process->command;

        if (! is_array($launched) || array_slice($launched, 0, 2) !== ['sh', '-c'] || ! str_starts_with((string) ($launched[2] ?? ''), 'set -m;')) {
            return false;
        }

        $operations = app(Operations::class);
        $artisan = $operations->artisan([]);
        $ran = array_slice($launched, 5);

        if (array_slice($ran, 0, count($artisan)) !== $artisan) {
            return false;
        }

        $ran = array_slice($ran, count($artisan));

        if ($key === null) {
            return true;
        }

        if ($launched[4] !== app(Paths::class)->log($key->fileName()) || ($ran[1] ?? null) !== "--operation={$key}") {
            return false;
        }

        return $command === null || $ran === [$command[0], "--operation={$key}", ...array_slice($command, 1)];
    }

    /**
     * Process results, for fakeDocker(), of the background processes that
     * Operations::dispatch() launches: each one prints $launch (the pid) and
     * runs nothing, or answers what $launch returns when it is a closure.
     *
     * @return array<string, mixed>
     */
    protected function operationLaunches(string|Closure $launch = "4242\n"): array
    {
        return ["'sh' '-c' 'set -m; *" => $launch instanceof Closure ? $launch : Process::result($launch)];
    }

    /**
     * Colima with the Dockyard machine stopped, and each operation launched in
     * the background ending at once, well unless its key is in $failing.
     *
     * @param  list<string>  $failing
     * @return ArrayObject<int, string> the key of each operation launched, in order
     */
    protected function fakeMachineAndOperations(array $failing = []): ArrayObject
    {
        $launched = new ArrayObject;
        $machine = json_encode(['name' => 'dockyard', 'status' => 'Stopped', 'cpus' => 4, 'memory' => 4 * 1024 ** 3, 'disk' => 100 * 1024 ** 3]);

        $this->fakeDocker(results: [
            $this->colimaCommand("'list' '--json'*") => Process::result($machine."\n"),
            ...$this->operationLaunches(function (PendingProcess $process) use ($launched, $failing) {
                $operation = collect((array) $process->command)->first(fn (string $argument) => str_starts_with($argument, '--operation='));

                if ($operation !== null) {
                    $key = OperationKey::parse(substr($operation, strlen('--operation=')));
                    $launched->append($key->value());
                    app(Operations::class)->finish($key, ! in_array($key->value(), $failing, true));
                }

                return Process::result("4242\n");
            }),
        ]);

        return $launched;
    }

    protected function isTeardown(PendingProcess $process): bool
    {
        return $this->isOperationLaunch($process, OperationKey::teardown(), ['dockyard:teardown']);
    }
}
