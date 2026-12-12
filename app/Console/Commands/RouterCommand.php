<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\AppliesRouterChanges;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;

/**
 * The router stack (Caddy): `up`, `down`, `status` (the default), `reload`
 * and `sync`. `up` waits for a teardown still running, which would otherwise
 * take the router down right after it started. Every action but `status`
 * holds the router, so the app does not work on it at the same time.
 */
class RouterCommand extends DockyardCommand
{
    use AppliesRouterChanges;

    protected $signature = 'dockyard:router
        {action=status : up, down, status, reload or sync}';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Manage the router stack (Caddy and certificates)';

    public function handle(Dockyard $dockyard, Operations $operations): int
    {
        return $this->dispatchAction([
            'up' => ['Router started', function () use ($dockyard, $operations) {
                $this->holdRouter();
                $this->startRouter($dockyard, $operations);
            }],
            'down' => ['Router stopped', function () use ($dockyard) {
                $this->holdRouter();
                $this->streaming('Stopping the router', fn (callable $output) => $dockyard->stopRouter($output));
                $this->components->info('The router stopped.');
            }],
            'status' => ['Router status', function () use ($dockyard) {
                foreach ($dockyard->routerStatus() as $role => $state) {
                    $this->components->twoColumnDetail($role, $this->coloredState($state));
                }
            }],
            'reload' => ['Router reloaded', function () use ($dockyard) {
                $this->holdRouter();
                $dockyard->reloadRouter();
                $this->components->info('Caddy reloaded its configuration.');
            }],
            'sync' => ['Configuration synced', function () use ($dockyard) {
                $this->holdRouter();
                $this->showSync($dockyard->sync());
            }],
        ]);
    }

    /**
     * Keep the router off the app's operations until this command ends.
     *
     * @throws DockyardException when the app or another command is working on the router
     */
    private function holdRouter(): void
    {
        $this->hold(OperationKey::router(), 'the router');
    }
}
