<?php

namespace App\Livewire\Settings;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\ShowsOperationLogs;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * The maintenance card of Settings: stop every project, the add-ons and the
 * router, after a confirmation, and show where the app writes its own log.
 */
class Maintenance extends Component
{
    use InteractsWithDesktop;
    use ShowsOperationLogs;

    public bool $confirmingTeardown = false;

    public function teardown(): void
    {
        $this->confirmingTeardown = false;
        $this->operate(OperationKey::teardown(), OperationLabel::StoppingEverything, ['dockyard:teardown']);
    }

    /**
     * Show in Finder the folder of the app's own log, to read it or attach
     * it when reporting a problem.
     */
    public function revealLogs(Dockyard $dockyard): void
    {
        $this->reveal($dockyard->appLogs());
    }

    public function render(Dockyard $dockyard, Operations $operations): View
    {
        $teardown = $operations->state(OperationKey::teardown());
        $confirmation = $dockyard->teardownConfirmation();

        return view('livewire.settings.maintenance', [
            'tearingDown' => $teardown->running,
            'question' => $confirmation['question']->localized(),
            'description' => $confirmation['description']->localized(),
            'failure' => $teardown->failure(),
            'dockerAvailable' => $dockyard->isDockerAvailable(),
            'logs' => PathMask::mask($dockyard->appLogs()),
            'poll' => $this->pollInterval($teardown->running ? '2s' : '15s'),
        ]);
    }

    /**
     * @return list<OperationKey>
     */
    protected function loggableOperations(): array
    {
        return [OperationKey::teardown()];
    }
}
