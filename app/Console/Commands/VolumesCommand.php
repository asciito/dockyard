<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ConfirmsDestructiveActions;
use App\Console\Summary;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;

/**
 * The volumes add-ons and generated projects left behind when they were
 * removed without deleting their data (LeftoverVolumes): `list` them, or
 * `remove` some, which deletes their data and asks first.
 */
class VolumesCommand extends DockyardCommand
{
    use ConfirmsDestructiveActions;

    protected $signature = 'dockyard:volumes
        {action=list : list or remove}
        {volume?* : With remove, the volumes to delete}
        {--all : With remove, every leftover volume}
        {--force : With remove, do not ask before deleting the data}
        {--json : With list, print JSON}';

    protected array $sharedParameters = ['operation'];

    protected $description = 'List or delete the volumes left over by removed add-ons and projects';

    public function handle(Dockyard $dockyard): int
    {
        return $this->dispatchAction([
            'list|ls' => ['Leftover volumes listed', fn () => $this->list($dockyard)],
            'remove|rm' => ['Leftover volumes deleted', fn () => $this->remove($dockyard)],
        ]);
    }

    private function list(Dockyard $dockyard): void
    {
        $volumes = $dockyard->leftoverVolumes();

        if ($this->wantsJson()) {
            $this->json($volumes);

            return;
        }

        if ($volumes === []) {
            $this->components->info('No volumes left over.');

            return;
        }

        $this->table(['Volume', 'Left by'], array_map(fn (array $volume) => [
            $volume['name'],
            $volume['kind'] === 'addon' ? "add-on {$volume['owner']}" : "project {$volume['owner']}",
        ], $volumes));
    }

    private function remove(Dockyard $dockyard): Summary
    {
        $names = $this->option('all') ? array_column($dockyard->leftoverVolumes(), 'name') : array_values($this->argument('volume'));

        if ($names === []) {
            throw new DockyardException('Name the volumes to delete, or use --all.');
        }

        $list = implode(', ', $names);

        if (! $this->confirmDestructive("Deleting {$list} deletes their data for good.", 'Delete these volumes and their data?')) {
            return $this->nothingWas('deleted');
        }

        $this->hold(OperationKey::volumes(), 'the leftover volumes');
        $this->streaming('Deleting the volumes', fn (callable $output) => $dockyard->removeLeftoverVolumes($names, $output));

        return new Summary("Deleted {$list}");
    }
}
