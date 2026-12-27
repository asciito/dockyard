<?php

namespace App\Console\Commands\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Message;
use App\Models\Project;

/**
 * The locks of a `dockyard:*` command (DockyardCommand): the operation the
 * app spawned it for (`--operation=`), whose outcome it reports, and what
 * the command changes (hold()), released when it ends or, with several
 * targets, before it goes on to the next one.
 */
trait HoldsOperations
{
    /**
     * The locks of what this command is changing (hold()).
     *
     * @var list<FileLock>
     */
    private array $heldLocks = [];

    /**
     * When the app spawned this command (`--operation=`), take the
     * operation's lock and keep it until the command ends: while it is
     * held, the app knows the operation is alive. Null when the command
     * runs on its own; false when another process holds the lock, recorded
     * in the operation unless another process runs it.
     */
    private function claimOperation(): FileLock|false|null
    {
        $operation = $this->operationKey();

        if ($operation === null) {
            return null;
        }

        $operations = $this->laravel->make(Operations::class);
        $lock = $operations->claim($operation);

        if ($lock === null) {
            $operations->refuse($operation);

            return false;
        }

        return $lock;
    }

    /**
     * Release what hold() took.
     */
    private function releaseHeldLocks(): void
    {
        foreach ($this->heldLocks as $held) {
            $held->release();
        }

        $this->heldLocks = [];
    }

    /**
     * The project this command changes ($slug, else the one it was given:
     * project()), kept off the app and other commands (hold()).
     *
     * @throws DockyardException when an operation or another command is working on the project
     */
    protected function holdProject(?string $slug = null): Project
    {
        $project = $this->project($slug);
        $this->hold(OperationKey::project($project->slug), $project->name);

        return $project;
    }

    /**
     * Keep what $key names off the app and other commands until this command
     * ends or goes on to its next target (DockyardCommand::performOnEach()):
     * take the lock its operations take. A command the app spawned for
     * that operation already holds it (claimOperation()).
     *
     * @param  string  $subject  what $key names, for the message when it is busy
     *
     * @throws DockyardException when an operation or another command is working on it
     */
    protected function hold(OperationKey $key, string $subject): void
    {
        if ($this->operationOption() === $key->value()) {
            return;
        }

        $this->heldLocks[] = $this->laravel->make(Operations::class)->hold($key)
            ?? throw new DockyardException('Dockyard is already working on :subject. Try again when it finishes.', ['subject' => $subject]);
    }

    /**
     * The key of the operation the app spawned this command for
     * (`--operation=`), as given, if any.
     */
    protected function operationOption(): ?string
    {
        return $this->optionIfDefined('operation') ?: null;
    }

    /**
     * The operation the app spawned this command for, or null when it runs
     * on its own or the key is not valid (perform() refuses it).
     */
    protected function operationKey(): ?OperationKey
    {
        return OperationKey::tryParse($this->operationOption() ?? '');
    }

    /**
     * Whether the app spawned this command (`--operation=`): it asked the
     * user already, and the command's output is the operation's log.
     */
    protected function launchedByTheApp(): bool
    {
        return $this->operationOption() !== null;
    }

    /**
     * Report the outcome to the operation's state file, when the app spawned
     * this command with a valid key.
     *
     * @param  list<Message>  $warnings
     */
    private function finishOperation(bool $successful, ?Message $message = null, array $warnings = []): void
    {
        $operation = $this->operationKey();

        if ($operation !== null) {
            $this->laravel->make(Operations::class)->finish($operation, $successful, $message, $warnings);
        }
    }

    /**
     * The project the command acts on (ResolvesProjects::project()).
     */
    abstract protected function project(?string $slug = null): Project;

    /**
     * The option $name, or null (DockyardCommand::optionIfDefined()).
     */
    abstract private function optionIfDefined(string $name): mixed;
}
