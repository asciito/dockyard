<?php

namespace App\Console\Commands\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\CaddyReload;
use App\Dockyard\Support\SyncSummary;

/**
 * For commands that start the router or rewrite its configuration: the
 * same steps and output as `dockyard router up` and `dockyard router sync`.
 */
trait AppliesRouterChanges
{
    private const TEARDOWN_WAIT_SECONDS = 120;

    /**
     * Start (or recreate) the router and rewrite every site. A teardown
     * still running (e.g. from ⌘Q right before relaunching the app) would
     * take the router down again right after it started, so it waits for it.
     */
    protected function startRouter(Dockyard $dockyard, Operations $operations): void
    {
        if ($operations->running(OperationKey::teardown())) {
            $this->line('Waiting for the running teardown to finish…');
            $operations->wait(OperationKey::teardown(), self::TEARDOWN_WAIT_SECONDS);
        }

        $this->streaming('Starting the router', fn (callable $output) => $dockyard->startRouter($output));
        $dockyard->sync();
        $this->components->info('The router is running.');
    }

    /**
     * What a sync covered and what Caddy did with it.
     */
    protected function showSync(SyncSummary $summary): void
    {
        $this->components->info('Router configuration synced.');
        $this->components->twoColumnDetail('Projects', (string) $summary->projects);
        $this->components->twoColumnDetail('Add-ons', (string) $summary->addons);
        $this->components->twoColumnDetail('Error pages', $summary->errorPagesLocale->name);
        $this->components->twoColumnDetail('Caddy', match ($summary->reload) {
            CaddyReload::Reloaded => '<fg=green>reloaded</>',
            CaddyReload::Unchanged => '<fg=gray>nothing changed, not reloaded</>',
            CaddyReload::RouterStopped => '<fg=gray>router stopped, loads it when it starts</>',
            CaddyReload::Rejected => '<fg=red>rejected it, keeps the previous one</>',
        });
    }

    /**
     * Run slow, streamed work (DockyardCommand::streaming()).
     *
     * @template TResult
     *
     * @param  callable(callable(string): void): TResult  $work
     * @return TResult
     */
    abstract protected function streaming(string $status, callable $work): mixed;
}
