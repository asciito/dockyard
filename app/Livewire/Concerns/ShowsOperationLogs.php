<?php

namespace App\Livewire\Concerns;

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use Livewire\Attributes\Locked;

/**
 * «View log» on the failure of an operation: the notice tells what went
 * wrong, and the log keeps what the commands printed. The component lists
 * the operations it shows (loggableOperations()); any other key is ignored,
 * so a request cannot open the log of something the screen does not show,
 * and the key is locked so a request cannot set it around that check.
 * The view includes `livewire.partials.operation-log` for the modal.
 */
trait ShowsOperationLogs
{
    /** Whether the log of an operation is open. */
    public bool $viewingOperationLog = false;

    /** The key of the operation whose log is open, if any. */
    #[Locked]
    public ?string $operationLogKey = null;

    /**
     * The operations whose log this component offers.
     *
     * @return list<OperationKey>
     */
    abstract protected function loggableOperations(): array;

    /**
     * Open the log of $key, when it is one this component shows.
     */
    public function showOperationLog(string $key): void
    {
        $allowed = array_map(fn (OperationKey $operation) => $operation->value(), $this->loggableOperations());

        $this->operationLogKey = in_array($key, $allowed, true) ? $key : null;
        $this->viewingOperationLog = $this->operationLogKey !== null;
    }

    /**
     * The open log, or «No log.» when none is open or it is empty. It keeps
     * the real paths: the code block masks the home folder on screen and
     * copies the original. For the view only: it is not an action.
     */
    protected function operationLog(): string
    {
        $key = $this->viewingOperationLog && $this->operationLogKey !== null
            ? OperationKey::tryParse($this->operationLogKey)
            : null;
        $log = $key === null ? '' : app(Operations::class)->log($key);

        return $log !== '' ? $log : __('No log.');
    }
}
