<?php

namespace App\Livewire\Concerns;

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;

/**
 * Every «start the Dockyard machine» in the interface: «Iniciar» and
 * «Reintentar» of the Docker callout in managed mode, the machine row of
 * «Entorno» and «Iniciar» of the container runtime card. After a failed
 * recovery from a drop, any of them recovers: the machine and what was
 * running before it stopped (patrones.md#si-la-máquina-se-detiene).
 * Used with InteractsWithDesktop; ShowsDockerCallout adds the callout's data.
 */
trait StartsTheMachine
{
    public function startMachine(Operations $operations): void
    {
        if ($operations->state(OperationKey::runtime())->label === OperationLabel::RecoveringMachine) {
            $this->operate(OperationKey::runtime(), OperationLabel::RecoveringMachine, ['dockyard:runtime', 'recover']);

            return;
        }

        $this->operate(OperationKey::runtime(), OperationLabel::StartingMachine, ['dockyard:runtime', 'start']);
    }
}
