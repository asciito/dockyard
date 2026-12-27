<?php

namespace App\Dockyard\Operations;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use Closure;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

/**
 * Long-running work (pulling images, building, starting containers) runs in
 * a detached `php artisan` process so the UI never blocks. Progress goes to
 * its log (OperationLog) and the state to its state file (OperationStore).
 *
 * The process holds ~/.dockyard/state/<file>.lock while it runs (claim()),
 * where <file> is the key's fileName(): an operation whose state says
 * running but whose lock is free, once its process had STARTUP_SECONDS to
 * take it, died without reporting, and reads as failed.
 */
class Operations
{
    /**
     * How long a new process has to take its lock. Until it does, its state
     * has no PID and a free lock does not mean it died.
     */
    private const STARTUP_SECONDS = 15;

    /** How long hold() waits for checks of the lock by other readers. */
    private const HOLD_WAIT_MILLISECONDS = 250;

    /** How long the new process waits for dispatch() to let the lock go. */
    private const CLAIM_WAIT_MILLISECONDS = 5000;

    public function __construct(
        private readonly Paths $paths,
        private readonly Host $host,
        private readonly OperationStore $store,
        private readonly OperationLog $log,
        private readonly string $php,
        private readonly string $artisan,
    ) {}

    /**
     * Why an operation did not start, or its process could not run it:
     * another process holds it.
     */
    public static function busy(): Message
    {
        return new Message('Another process is already working on this. Try again when it finishes.');
    }

    /**
     * Start an artisan command in the background. The key goes right after
     * the command name, so the arguments can end with `--` and values that
     * look like options are read as arguments.
     *
     * Nothing starts while the operation runs. When a process that is not
     * an operation holds its lock (a command typed in the terminal), the
     * operation is recorded as failed, so the interface says why. $notify
     * marks an operation launched from the app: the supervisor announces
     * its result when the window is not in front. $step is the step it
     * starts in, already there before its process runs. $target names the
     * service or the database it works on, when it is only one. Returns
     * whether it started the process; when the process cannot be started,
     * the operation is recorded as failed.
     *
     * @param  non-empty-list<string>  $arguments  artisan command and arguments
     */
    public function dispatch(OperationKey $key, OperationLabel $label, array $arguments, bool $notify = false, ?Message $step = null, ?string $target = null): bool
    {
        // Holding the lock while the state is written keeps two dispatches
        // of the same key from both starting a process.
        $lock = $this->hold($key);

        if ($lock === null) {
            if (! $this->stored($key)->running) {
                $this->write($key, OperationState::started($label, target: $target)->finished(false, self::busy()));
            }

            return false;
        }

        try {
            $this->log->start($key, $label);

            $state = OperationState::started($label, notify: $notify, target: $target)->withStep($step);
            $this->write($key, $state);

            [$command, $rest] = [$arguments[0], array_slice($arguments, 1)];

            if ($this->detach($this->log->file($key), $this->artisan([$command, "--operation={$key}", ...$rest])) === null) {
                $this->write($key, $state->finished(false, new Message('The background process could not be started.')));

                return false;
            }
        } finally {
            $lock->release();
        }

        return true;
    }

    /**
     * Take the operation's lock for this process, to act on its subject
     * without an operation (the CLI does, from the terminal). Null while
     * the operation runs or another process holds the lock. An operation
     * whose process ended without reporting is recorded as failed.
     */
    public function hold(OperationKey $key): ?FileLock
    {
        if ($this->running($key)) {
            return null;
        }

        $lock = FileLock::acquire($this->lockFile($key), self::HOLD_WAIT_MILLISECONDS, inherited: false);

        if ($lock === null) {
            return null;
        }

        $state = $this->stored($key);

        // A process that was just started has not taken the lock yet.
        if ($this->isStarting($state)) {
            $lock->release();

            return null;
        }

        // Its process ended without reporting: it failed, and its PID is
        // no longer one to end.
        if ($state->running) {
            $this->write($key, $this->died($state));
        }

        return $lock;
    }

    /**
     * Take the operation's lock for the process that runs it, and record the
     * process in its state and in the lock's file, which cancel() compares.
     * The process keeps the lock until it ends; null when another process
     * holds it. The processes it starts do not inherit
     * the lock: a daemon or a detached child would otherwise keep the
     * operation busy after its process died.
     */
    public function claim(OperationKey $key): ?FileLock
    {
        $lock = FileLock::acquire($this->lockFile($key), self::CLAIM_WAIT_MILLISECONDS, inherited: false);
        $state = $this->stored($key);

        if ($lock !== null && $state->running) {
            $pid = getmypid() ?: null;
            $lock->write((string) $pid);
            $this->write($key, $state->withPid($pid));
        }

        return $lock;
    }

    /**
     * Record that the process started for the operation could not claim it
     * (busy()). Not when its state is running with a PID: that is another
     * process, which did claim it, and the state is its own to write. A
     * process that lost the claim never recorded its PID.
     */
    public function refuse(OperationKey $key): void
    {
        $state = $this->stored($key);

        if ($state->running && $state->pid !== null) {
            return;
        }

        $this->finish($key, false, self::busy());
    }

    /**
     * Start $command in the background, appending its output to $log, and
     * return its PID. `set -m` gives it its own process group, so it outlives
     * the app even when the app's group is signalled on quit. The log is
     * created here when missing: the shell's `>>` would create it with the
     * normal umask, readable by other users.
     *
     * @param  list<string>  $command
     */
    public function detach(string $log, array $command): ?int
    {
        $this->paths->ensure();

        if (! is_file($log)) {
            PrivateFile::put($log, '');
        }

        $result = Process::env($this->environment())->run([
            'sh', '-c', 'set -m; log="$1"; shift; nohup "$@" >>"$log" 2>&1 </dev/null & echo $!',
            'sh', $log, ...$command,
        ]);

        return (int) trim($result->output()) ?: null;
    }

    /**
     * Start `php artisan` with $arguments as a child of this process, with
     * the environment detach() gives, and return without waiting: the caller
     * watches it, reads what it prints and ends it. Unlike an operation it has
     * no state, log or lock; it is for the supervisor's own short checks.
     *
     * @param  list<string>  $arguments  artisan command and arguments
     */
    public function startArtisan(array $arguments): InvokedProcess
    {
        return Process::env($this->environment())->start($this->artisan($arguments));
    }

    /**
     * @param  list<string>  $arguments  artisan command and arguments
     * @return list<string>
     */
    public function artisan(array $arguments): array
    {
        return [$this->php, $this->artisan, ...$arguments];
    }

    /**
     * The detached command must see the same Dockyard home and user home as the
     * app: some servers (e.g. `php artisan serve`) strip HOME from the
     * environment, and without it the registry and Docker's context are lost.
     *
     * @return array<string, string>
     */
    private function environment(): array
    {
        return [
            'DOCKYARD_HOME' => $this->paths->home(),
            'HOME' => HomeDirectory::user(),
        ];
    }

    /**
     * Record that the operation ended, for the UI to show its result. The
     * command that ran it calls this through `--operation=<key>`. $message
     * says why it failed; $warnings, what the user should know about an
     * operation that still worked.
     *
     * An operation that forgot itself (unlinking a project, removing an
     * add-on) reports nothing: its subject is gone, and so is everything
     * Dockyard kept about it.
     *
     * @param  list<Message>  $warnings
     */
    public function finish(OperationKey $key, bool $successful, ?Message $message = null, array $warnings = []): void
    {
        if ($this->store->wasForgotten($key)) {
            return;
        }

        $this->write($key, $this->state($key)->finished($successful, $message, $warnings));
    }

    /**
     * Publish what the running operation is doing now, or that it is no
     * longer doing anything it tells. Only the process that runs it calls
     * this.
     */
    public function step(OperationKey $key, ?Message $step): void
    {
        $state = $this->stored($key);

        if ($state->running) {
            $this->write($key, $state->withStep($step));
        }
    }

    /**
     * The operation's state. One that says running but whose process ended
     * without reporting reads as failed. Reading never records a result; a
     * damaged state file is only set aside (JsonFile::read()).
     */
    public function state(OperationKey $key): OperationState
    {
        $state = $this->stored($key);

        if ($state->running && ! $this->isStarting($state) && ! FileLock::isHeld($this->lockFile($key))) {
            return $this->died($state);
        }

        return $state;
    }

    /**
     * The state of every operation Dockyard knows of, by key, as state()
     * reads it.
     *
     * @return array<string, OperationState>
     */
    public function states(): array
    {
        $states = [];

        foreach ($this->store->keys() as $key) {
            $states[$key->value()] = $this->state($key);
        }

        return $states;
    }

    /**
     * Whether the operation is still running.
     */
    public function running(OperationKey $key): bool
    {
        return $this->state($key)->running;
    }

    /**
     * Cancel the operation: end its process and what it started, and record
     * it as cancelled, with a last line in its log. False when there is
     * nothing to cancel: it is not running, its process has not claimed it
     * yet, or it ended meanwhile. Only the process whose PID the operation's lock
     * holds is ended, so a PID the system gave to another process is never
     * touched.
     */
    public function cancel(OperationKey $key): bool
    {
        $state = $this->stored($key);

        if (! $state->running || $state->pid === null || FileLock::holder($this->lockFile($key)) !== (string) $state->pid) {
            return false;
        }

        $this->host->terminate($state->pid);

        // It may have ended on its own just before; then its result stands.
        if (! $this->stored($key)->running) {
            return false;
        }

        $this->write($key, $state->cancel());
        $this->log->append($key, 'Cancelled');

        return true;
    }

    /**
     * Record as failed every operation whose process ended without
     * reporting, for instance because the computer restarted. Called when
     * the app starts.
     */
    public function settleOrphans(): void
    {
        foreach ($this->store->keys() as $key) {
            if (! $this->stored($key)->running) {
                continue;
            }

            $state = $this->state($key);

            if (! $state->running) {
                $this->write($key, $state);
            }
        }
    }

    /**
     * Wait up to $seconds for the operation to finish. Returns false when it
     * is still running afterwards.
     */
    public function wait(OperationKey $key, int $seconds): bool
    {
        $deadline = now()->addSeconds($seconds);

        while ($this->running($key)) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                return false;
            }

            Sleep::for(500)->milliseconds();
        }

        return true;
    }

    /**
     * Start each batch in turn: the operations of a batch at once, waiting
     * for all of them, $seconds at most each, before the next batch. Each
     * batch is read only when its turn comes, once the one before it was
     * waited for, so what changed meanwhile is what starts. One that fails
     * does not stop the rest.
     *
     * @param  list<Closure(): list<OperationRequest>>  $batches
     *
     * @throws DockyardException naming every one that failed, once all were waited for
     */
    public function startInOrder(array $batches, int $seconds): void
    {
        $failed = [];

        foreach ($batches as $batch) {
            $failed = [...$failed, ...$this->startEach($batch(), $seconds)];
        }

        if ($failed !== []) {
            throw new DockyardException('Could not start :names.', ['names' => implode(', ', $failed)]);
        }
    }

    /**
     * Start each operation at once and wait for all of them, $seconds at
     * most each. One the user already launched is neither started again
     * nor waited for.
     *
     * @param  list<OperationRequest>  $requests
     * @return list<string> the names of those that failed
     */
    private function startEach(array $requests, int $seconds): array
    {
        $started = array_filter(
            $requests,
            fn (OperationRequest $request) => $this->dispatch($request->key, $request->label, $request->command),
        );

        $failed = [];

        foreach ($started as $request) {
            $this->wait($request->key, $seconds);

            if ($this->state($request->key)->failed()) {
                $failed[] = $request->name;
            }
        }

        return $failed;
    }

    /**
     * Forget the operation: its state and its log. Its lock file stays: a
     * process may hold the lock, and with the file gone another process
     * would take a new lock on a new file while the first still runs.
     */
    public function forget(OperationKey $key): void
    {
        $this->store->forget($key);
        $this->log->forget($key);
    }

    /**
     * The last $lines lines of the operation's log, or an empty string when
     * it has none.
     */
    public function log(OperationKey $key, int $lines = 400): string
    {
        return $this->log->lastLines($key, $lines);
    }

    /**
     * The state as written, without checking whether its process is alive.
     */
    private function stored(OperationKey $key): OperationState
    {
        return $this->store->read($key);
    }

    /**
     * $state, of a process that ended without reporting, as failed.
     */
    private function died(OperationState $state): OperationState
    {
        return $state->finished(false, new Message('The operation stopped unexpectedly. Check the log.'));
    }

    /**
     * Whether $state is of a process that was started but has not taken its
     * lock yet: running, without a PID, and started moments ago, not in the
     * future.
     */
    private function isStarting(OperationState $state): bool
    {
        return $state->running
            && $state->pid === null
            && $state->startedAt?->greaterThan(now()->subSeconds(self::STARTUP_SECONDS)) === true
            && $state->startedAt->lessThanOrEqualTo(now());
    }

    private function write(OperationKey $key, OperationState $state): void
    {
        $this->store->write($key, $state);
    }

    private function lockFile(OperationKey $key): string
    {
        return $this->paths->operationLock($key->fileName());
    }
}
