<?php

namespace App\Livewire;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\View\OperationOutcome;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Shows a toast when an operation launched from the main window ends: success,
 * danger or warning (docs/diseno/patrones.md#operación-en-curso, points 4 to
 * 6). operate() tells it what it launched. It lives in the window's layout
 * and is kept across wire:navigate, so the toast still shows after moving to
 * another page.
 */
class OperationOutcomes extends Component
{
    use InteractsWithDesktop;

    /** operate() launched the operation whose key it carries. */
    public const OPERATION_STARTED = 'operation-started';

    /**
     * The keys of the operations launched from this window that have not
     * ended yet.
     *
     * @var list<string>
     */
    #[Locked]
    public array $watching = [];

    /**
     * On every request after the first (a notice, a poll): announce what
     * ended since the last one.
     */
    public function hydrate(Operations $operations, Dockyard $dockyard): void
    {
        $this->announceEnded($operations, $dockyard);
    }

    /**
     * Follow an operation this window launched. A quick one may have ended
     * already, and the notice that said so came before this: it is checked
     * at once.
     */
    #[On(self::OPERATION_STARTED)]
    public function watch(string $key, Operations $operations, Dockyard $dockyard): void
    {
        if (OperationKey::tryParse($key) === null || in_array($key, $this->watching, true)) {
            return;
        }

        $this->watching[] = $key;
        $this->announceEnded($operations, $dockyard);
    }

    public function render(): View
    {
        return view('livewire.operation-outcomes', [
            'poll' => $this->watching === [] ? null : $this->pollInterval('2s'),
        ]);
    }

    private function announceEnded(Operations $operations, Dockyard $dockyard): void
    {
        foreach ($this->watching as $value) {
            $key = OperationKey::parse($value);
            $state = $operations->state($key);

            if ($state->running) {
                continue;
            }

            $this->watching = array_values(array_diff($this->watching, [$value]));
            $outcome = OperationOutcome::of($key, $state, $dockyard);

            if ($outcome !== null) {
                $this->toast($outcome->toast());
            }
        }
    }
}
