<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsResourceOptions;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Support\Message;

/**
 * Internal: install what this Mac lacks for a mode, with Homebrew, and in
 * managed mode create the Dockyard machine last; with --upgrade, update
 * the formulae Dockyard installed instead. The setup assistant runs
 * it as the `setup` operation; the `dockyard` script has no order for it,
 * because only the app installs tools. Each step is
 * published in the operation, for the assistant to say where it is.
 */
class SetupCommand extends DockyardCommand
{
    use ReadsResourceOptions;

    protected $signature = 'dockyard:setup
        {--mode= : external (your own Docker) or managed (the Dockyard machine)}
        {--cpus= : In managed mode, the CPUs of the machine (default: the proposal for this Mac)}
        {--memory= : Its memory in GB}
        {--disk= : Its disk in GB}
        {--tunnel=* : Also install a program for sharing projects: cloudflare or ngrok}
        {--upgrade : Update with Homebrew the tools Dockyard installed, instead of installing}';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Internal: install what Dockyard needs with Homebrew';

    /**
     * Installing needs no registry: it runs before there is anything in it.
     */
    protected function needsRegistry(): bool
    {
        return false;
    }

    public function handle(Dockyard $dockyard, Operations $operations): int
    {
        $operation = $this->operationKey();

        if ($this->option('upgrade')) {
            return $this->perform('Tools updated', function () use ($dockyard) {
                $this->streaming('Updating Dockyard\'s tools', fn (callable $output) => $dockyard->updateTools($output));
                $this->components->info('Dockyard\'s tools are up to date.');
            });
        }

        return $this->perform('Dockyard is ready', function () use ($dockyard, $operations, $operation) {
            $mode = RuntimeMode::tryFrom((string) $this->option('mode'))
                ?? throw new DockyardException('--mode must be external or managed.');

            if ($mode === RuntimeMode::External && $this->hasResourceOptions()) {
                throw new DockyardException('--cpus, --memory and --disk are only for the Dockyard machine (--mode=managed).');
            }

            $resources = $mode === RuntimeMode::Managed ? $this->resourceOptions($dockyard->proposedResources()) : null;

            $tunnels = array_values(array_map(
                fn (mixed $tunnel) => ShareProvider::tryFrom((string) $tunnel) ?? throw new DockyardException('--tunnel must be cloudflare or ngrok.'),
                (array) $this->option('tunnel'),
            ));

            $this->streaming('Installing what Dockyard needs', fn (callable $output) => $dockyard->installForMode(
                $mode,
                $resources,
                step: function (Message $step) use ($operations, $operation): void {
                    if ($operation !== null) {
                        $operations->step($operation, $step);
                    }
                },
                output: $output,
                tunnels: $tunnels,
            ));
            $this->components->info('Dockyard has everything it needs.');
        });
    }
}
