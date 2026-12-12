<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;

/**
 * Internal: what the app runs as the `launch` operation when it opens.
 * It makes Docker answer, opening it when it does not, and starts the
 * router and the marked add-ons and projects. Each step of getting
 * Docker ready is published in the operation's state, for the launch
 * layer.
 */
class LaunchCommand extends DockyardCommand
{
    protected $signature = 'dockyard:launch';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Internal: start Docker, the router and what is marked to start when Dockyard opens';

    public function handle(Dockyard $dockyard, Operations $operations): int
    {
        $operation = $this->operationKey();

        return $this->perform('Dockyard started', function () use ($dockyard, $operations, $operation) {
            $this->streaming('Starting Dockyard', fn (callable $output) => $dockyard->launch(
                step: function (?Message $step) use ($operations, $operation, $output): void {
                    if ($operation !== null) {
                        $operations->step($operation, $step);
                    }

                    $output(($step?->english() ?? 'Docker is answering.').PHP_EOL);
                },
                output: $output,
            ));

            $this->components->info('Everything marked to start on launch is running.');
        });
    }
}
