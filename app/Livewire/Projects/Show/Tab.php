<?php

namespace App\Livewire\Projects\Show;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Models\Project;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * A tab of the project page. The page mounts only the tab on screen, so a
 * poll reads just what that tab shows, and each tab refreshes on its own:
 * on the supervisor's notices and on its fallback poll. The page tells it
 * whether the project has an operation running ($busy), so the actions
 * that would start another one are not available wherever the first was
 * launched.
 */
abstract class Tab extends Component
{
    use InteractsWithDesktop;

    /** Sent when a tab started an operation, for the page header to show it. */
    public const OPERATION_STARTED = 'project-operation-started';

    #[Locked]
    public string $slug;

    #[Reactive]
    public bool $busy = false;

    /** Whether this request asked for an operation: $busy says so only once the page draws again. */
    protected bool $askedForOperation = false;

    /** The project, read once per request. */
    private ?Project $project = null;

    /**
     * On every request after the first: once the project is gone, the tab
     * draws nothing more, since the page takes the user elsewhere
     * (Show::hydrate()).
     */
    public function hydrate(Dockyard $dockyard): void
    {
        $this->project = $dockyard->project($this->slug);

        if ($this->project === null) {
            $this->skipRender();
        }
    }

    /**
     * Launch an operation on the project and let the page know, so its
     * header shows it at once. $target is the service it works on, when it
     * is only one.
     *
     * @param  non-empty-list<string>  $command  artisan command and arguments
     */
    protected function operateOnProject(OperationLabel $label, array $command, ?string $target = null): void
    {
        $this->operate(OperationKey::project($this->slug), $label, $command, target: $target);
        $this->askedForOperation = true;
        $this->dispatch(self::OPERATION_STARTED);
    }

    /**
     * The tab's wire:poll interval: the page's pace, faster while an
     * operation runs.
     */
    protected function poll(bool $followsLog = false): string
    {
        return $this->pollInterval($this->busy ? '1500ms' : '6s', $followsLog);
    }

    protected function project(): Project
    {
        return $this->project ??= app(Dockyard::class)->projectOrFail($this->slug);
    }

    /**
     * Forget the project read in this request, after changing it.
     */
    protected function forgetProject(): void
    {
        $this->project = null;
    }
}
