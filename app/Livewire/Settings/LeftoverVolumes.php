<?php

namespace App\Livewire\Settings;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\ShowsOperationLogs;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The «Volúmenes sin dueño» card of Settings (patrones.md#volúmenes-sin-dueño):
 * the volumes removed add-ons and generated projects left in Docker, and
 * deleting them after a confirmation that names each one. Listing asks
 * Docker, so the card loads on its own (lazy) and asks only when it loads,
 * on «Volver a comprobar», when a deletion ends and when Docker starts or
 * stops answering, not on every poll.
 *
 * @phpstan-import-type LeftoverVolume from \App\Dockyard\Docker\LeftoverVolumes
 */
#[Lazy]
class LeftoverVolumes extends Component
{
    use InteractsWithDesktop;
    use ShowsOperationLogs;

    /**
     * The leftover volumes Docker listed, or null when it did not answer.
     *
     * @var list<LeftoverVolume>|null
     */
    #[Locked]
    public ?array $volumes = null;

    /** When Docker was last asked, to list again once a deletion ends. */
    #[Locked]
    public int $checkedAt = 0;

    /** Whether Docker answered at the last check, to check again when that changes. */
    #[Locked]
    public bool $dockerAnswered = false;

    public bool $confirmingRemove = false;

    /**
     * The volumes the open confirmation deletes: set by confirmRemove(), so
     * the dialog names exactly what remove() deletes.
     *
     * @var list<string>
     */
    #[Locked]
    public array $removing = [];

    public function mount(Dockyard $dockyard): void
    {
        $this->check($dockyard);
    }

    /**
     * List again when Docker started or stopped answering, or a deletion
     * ended after the last check.
     */
    public function hydrate(Dockyard $dockyard, Operations $operations): void
    {
        $finishedAt = $operations->state(OperationKey::volumes())->finishedAt;

        // The same second counts: timestamps are stored in seconds.
        if ($dockyard->isDockerAvailable() !== $this->dockerAnswered
            || ($finishedAt !== null && $finishedAt->getTimestamp() >= $this->checkedAt)) {
            $this->check($dockyard);
        }
    }

    public function recheck(Dockyard $dockyard): void
    {
        $this->check($dockyard);
    }

    /**
     * Ask before deleting the volume $name, or every leftover volume listed.
     * The command checks again that each one is left over.
     */
    public function confirmRemove(?string $name = null): void
    {
        $leftovers = array_column($this->volumes ?? [], 'name');
        $this->removing = $name === null ? $leftovers : array_values(array_intersect($leftovers, [$name]));
        $this->confirmingRemove = $this->removing !== [];
    }

    /**
     * Delete the confirmed volumes in the background: Docker may take a
     * while, and the command checks again that each one is left over.
     */
    public function remove(): void
    {
        $this->confirmingRemove = false;

        if ($this->removing !== []) {
            $this->operate(OperationKey::volumes(), OperationLabel::DeletingVolumes, ['dockyard:volumes', 'remove', '--', ...$this->removing]);
        }
    }

    public function placeholder(): View
    {
        return view('livewire.placeholders.leftover-volumes');
    }

    public function render(Operations $operations): View
    {
        $deleting = $operations->state(OperationKey::volumes());

        $single = count($this->removing) === 1;

        return view('livewire.settings.leftover-volumes', [
            'rows' => array_map(fn (array $volume) => [
                'name' => $volume['name'],
                'owner' => $volume['kind'] === 'addon'
                    ? __('The add-on :name', ['name' => $volume['owner']])
                    : __('The project :name', ['name' => $volume['owner']]),
            ], $this->volumes ?? []),
            'confirmTitle' => $single
                ? __('Delete the volume :volume?', ['volume' => $this->removing[0]])
                : __('Delete :count volumes?', ['count' => count($this->removing)]),
            'confirmDescription' => $single
                ? __('It is deleted with all its data. This cannot be undone.')
                : __('They are deleted with all their data: :volumes. This cannot be undone.', ['volumes' => implode(', ', $this->removing)]),
            'busy' => $deleting->running,
            'failure' => $deleting->failure(),
            'poll' => $this->pollInterval($deleting->running ? '2s' : '30s'),
        ]);
    }

    private function check(Dockyard $dockyard): void
    {
        $this->checkedAt = now()->getTimestamp();
        $this->dockerAnswered = $dockyard->isDockerAvailable();

        try {
            $this->volumes = $this->dockerAnswered ? $dockyard->leftoverVolumes() : null;
        } catch (DockyardException) {
            $this->volumes = null;
        }
    }

    /**
     * @return list<OperationKey>
     */
    protected function loggableOperations(): array
    {
        return [OperationKey::volumes()];
    }
}
