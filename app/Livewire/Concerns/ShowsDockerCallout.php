<?php

namespace App\Livewire\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Runtime\RuntimeMode;
use App\View\PathMask;

/**
 * The data of the Docker callout on the projects list, the project page and
 * the add-ons list. Its «Iniciar» and «Reintentar» buttons call
 * startMachine(), so the trait brings StartsTheMachine.
 */
trait ShowsDockerCallout
{
    use StartsTheMachine;

    /**
     * What the Docker callout needs: whether Dockyard uses its own machine,
     * whether it is starting, whether it starts on its own after a drop,
     * and why that failed.
     *
     * @return array{machine: bool, starting: bool, recovering: bool, failure: string|null}
     */
    protected function dockerCallout(Dockyard $dockyard, Operations $operations): array
    {
        $runtime = $operations->state(OperationKey::runtime());
        $recovery = $runtime->label === OperationLabel::RecoveringMachine;

        return [
            'machine' => $dockyard->runtimeMode() === RuntimeMode::Managed,
            'starting' => $runtime->running,
            'recovering' => $recovery && $runtime->running,
            'failure' => $recovery && $runtime->failed() ? PathMask::mask((string) $runtime->failure()) : null,
        ];
    }
}
