<?php

namespace App\Livewire\Addons\Manage;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationLabel;
use App\Livewire\Addons\Index;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Models\Addon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * A section of an add-on's panel. The panel mounts only the section on
 * screen, and each one refreshes on its own. The panel tells it whether the
 * add-on has an operation running ($busy), so the actions that would start
 * another one go away.
 */
abstract class Section extends Component
{
    use InteractsWithDesktop;

    /** The add-on's key. */
    #[Locked]
    public string $addon;

    #[Reactive]
    public bool $busy = false;

    /** The add-on, read once per request. */
    private ?Addon $model = null;

    /**
     * On every request after the first: once the add-on is gone, the
     * section draws nothing more, since the panel closes (Manage::hydrate()).
     */
    public function hydrate(Dockyard $dockyard): void
    {
        $this->model = $dockyard->addon($this->addon);

        if ($this->model === null) {
            $this->skipRender();
        }
    }

    /**
     * Launch an operation on the add-on and let the page and the panel know,
     * so they show it at once.
     */
    protected function operateOnAddon(OperationLabel $label): void
    {
        $this->controlAddon($this->addon, $label);
        $this->dispatch(Index::CHANGED);
    }

    /**
     * The section's wire:poll interval: the page's pace, faster while an
     * operation runs.
     */
    protected function poll(): string
    {
        return $this->pollInterval($this->busy ? '2s' : '8s');
    }

    protected function addon(): Addon
    {
        return $this->model ??= app(Dockyard::class)->addon($this->addon) ?? abort(404);
    }

    /**
     * Forget the add-on read in this request, after changing it.
     */
    protected function forgetAddon(): void
    {
        $this->model = null;
    }
}
