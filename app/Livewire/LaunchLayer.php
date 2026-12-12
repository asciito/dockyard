<?php

namespace App\Livewire;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * The launch layer (patrones.md#arranque): while the launch
 * gets Docker ready, it covers the main window and says the current step;
 * it goes once Docker answers. When the launch fails before Docker answers,
 * it says why and offers to try again. What decides is Docker, not the
 * step: with Docker answering it never shows. It lives in the window's
 * layout and is kept across wire:navigate, so «Continue without Docker»
 * holds until the window opens again.
 */
class LaunchLayer extends Component
{
    use InteractsWithDesktop;

    /** Whether it covers the window: bound to the dialog. */
    public bool $shown = false;

    /** The user chose to go on without Docker. */
    public bool $dismissed = false;

    public bool $showingLog = false;

    public function mount(Dockyard $dockyard, Operations $operations): void
    {
        $this->followTheLaunch($dockyard, $operations);
    }

    public function hydrate(Dockyard $dockyard, Operations $operations): void
    {
        $this->followTheLaunch($dockyard, $operations);
    }

    public function continueWithoutDocker(): void
    {
        $this->dismissed = true;
        $this->shown = false;
    }

    /**
     * Run the launch again, from the start.
     */
    public function retry(): void
    {
        $this->launchDockyard();
    }

    public function render(Operations $operations): View
    {
        // Hidden, the layer shows nothing of the launch: its state is not read again.
        $launch = $this->shown ? $operations->state(OperationKey::launch()) : null;
        $failed = $launch?->failed() ?? false;

        return view('livewire.launch-layer', [
            'failed' => $failed,
            'step' => $launch?->step?->localized() ?? __('Waiting for Docker…'),
            'failure' => $failed ? PathMask::mask((string) $launch->failure()) : null,
            'log' => $this->shown && $this->showingLog ? $operations->log(OperationKey::launch()) : null,
            'poll' => $this->pollInterval('5s'),
        ]);
    }

    /**
     * Cover the window, or stop covering it, as the launch goes. When the
     * launch found a mandatory check failing, the assistant says what is
     * missing instead.
     */
    private function followTheLaunch(Dockyard $dockyard, Operations $operations): void
    {
        $pendingCheck = $dockyard->pendingCheck() !== null;

        if ($pendingCheck) {
            $this->redirectRoute('onboarding', navigate: true);
        }

        $this->shown = ! $this->dismissed && ! $pendingCheck && $this->coversTheWindow($operations->state(OperationKey::launch()), $dockyard);
    }

    /**
     * Whether the launch is getting Docker ready, or failed to, and Docker
     * does not answer yet.
     */
    private function coversTheWindow(OperationState $launch, Dockyard $dockyard): bool
    {
        $gettingDockerReady = $launch->running && $launch->step !== null;

        if (! $gettingDockerReady && ! $launch->failed()) {
            return false;
        }

        return ! $dockyard->isDockerAvailable();
    }
}
