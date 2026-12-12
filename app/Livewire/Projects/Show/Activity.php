<?php

namespace App\Livewire\Projects\Show;

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use Illuminate\Contracts\View\View;

/**
 * The Activity tab: the log of the project's last operation and, while one
 * runs, the way to cancel it. It is the only tab that polls at the pace of
 * the work inside the app, since the supervisor does not watch logs.
 */
class Activity extends Tab
{
    /** Whether the dialog that cancels the running operation is open. */
    public bool $confirmingCancel = false;

    /**
     * Cancel the project's running operation, after the confirmation.
     */
    public function cancelOperation(): void
    {
        $this->confirmingCancel = false;
        $this->cancelRunning(OperationKey::project($this->slug), fn () => $this->project()->name);
    }

    public function render(Operations $operations): View
    {
        $key = OperationKey::project($this->slug);
        $operation = $operations->state($key);

        return view('livewire.projects.show.activity', [
            'project' => $this->project(),
            'operation' => $operation,
            'description' => $this->description($operation),
            'log' => $operations->log($key, 200),
            'poll' => $this->poll(followsLog: $operation->running),
        ]);
    }

    /**
     * What the project did last and when: «Iniciando · hace 1 min».
     */
    private function description(OperationState $operation): string
    {
        $description = $operation->labelText(__('No recent operations'));

        if ($operation->cancelled && $operation->finishedAt !== null) {
            return __(':operation · cancelled :time', ['operation' => $description, 'time' => $operation->finishedAt->diffForHumans()]);
        }

        if ($operation->startedAt !== null) {
            return $description.' · '.$operation->startedAt->diffForHumans();
        }

        return $description;
    }
}
