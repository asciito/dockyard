<?php

namespace App\Livewire\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Operations\OperationType;
use Illuminate\Support\Collection;

/**
 * The provisional cards of a list: what is being added and does not exist
 * yet, and what could not be added until it is discarded. Their operation
 * goes by the name being added. «View log» opens its log through
 * ShowsOperationLogs, which only offers the logs of these cards. Each card
 * includes `livewire.partials.pending-actions`, and the view includes
 * `livewire.partials.operation-log` with the title of pendingLogTitle().
 *
 * @phpstan-type PendingRow array{key: string, name: string, initials: string, busy: bool, working: ?string, failure: string}
 */
trait ShowsPendingAdds
{
    use ShowsOperationLogs;

    /**
     * The type of the operations that add what this list shows.
     */
    abstract protected function pendingType(): OperationType;

    /**
     * Whether $name already exists: its provisional card gives way to its own.
     */
    abstract protected function isAdded(Dockyard $dockyard, string $name): bool;

    /**
     * Forget what could not be added: its card goes away.
     */
    public function discard(string $name, Dockyard $dockyard, Operations $operations): void
    {
        $key = OperationKey::tryParse("{$this->pendingType()->value}:{$name}");

        if ($key === null || $this->isAdded($dockyard, $name) || $operations->running($key)) {
            return;
        }

        $operations->forget($key);
        $this->reset('viewingOperationLog', 'operationLogKey');
    }

    /**
     * The logs this list offers: those of its provisional cards.
     *
     * @return list<OperationKey>
     */
    protected function loggableOperations(): array
    {
        return $this->pendingOperations(app(Dockyard::class), app(Operations::class))
            ->map(fn (array $row) => $row['key'])
            ->values()
            ->all();
    }

    /**
     * What the provisional cards show.
     *
     * @return Collection<int, PendingRow>
     */
    protected function pending(Dockyard $dockyard, Operations $operations): Collection
    {
        return $this->pendingOperations($dockyard, $operations)
            ->map(fn (array $row) => [
                'key' => $row['key']->value(),
                'name' => (string) $row['key']->subject,
                'initials' => strtoupper(substr((string) $row['key']->subject, 0, 2)),
                'busy' => $row['operation']->running,
                'working' => $row['operation']->running ? $row['operation']->labelText() : null,
                'failure' => $this->failureOf($row['key'], $row['operation']),
            ])
            ->values();
    }

    /**
     * The title of the open log: «Log of shop».
     */
    protected function pendingLogTitle(): string
    {
        $key = $this->operationLogKey !== null ? OperationKey::tryParse($this->operationLogKey) : null;

        return $key?->subject !== null ? __('Log of :name', ['name' => $key->subject]) : __('Log');
    }

    /**
     * The wire:poll interval of the list: faster while something on it is
     * busy, and following the log while one is open.
     */
    protected function listPoll(bool $busy): string
    {
        return $this->pollInterval($busy ? '2s' : '8s', followsLog: $busy && $this->viewingOperationLog);
    }

    /**
     * The «Adding» operations running or failed whose subject does not
     * exist yet.
     *
     * @return Collection<string, array{key: OperationKey, operation: OperationState}>
     */
    private function pendingOperations(Dockyard $dockyard, Operations $operations): Collection
    {
        return collect($operations->states())
            ->map(fn (OperationState $state, string $key) => ['key' => OperationKey::parse($key), 'operation' => $state])
            ->filter(fn (array $row) => $row['key']->type === $this->pendingType()
                && $row['operation']->label === OperationLabel::Adding
                && ($row['operation']->running || $row['operation']->failed())
                && ! $this->isAdded($dockyard, (string) $row['key']->subject));
    }
}
