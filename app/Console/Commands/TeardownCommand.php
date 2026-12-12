<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;

/**
 * Stops every registered project, the add-ons and the router: what the app
 * does when it quits. Fails, naming them, when some could not be stopped,
 * and when the app is already stopping everything.
 */
class TeardownCommand extends DockyardCommand
{
    protected $signature = 'dockyard:teardown';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Stop every project, add-on and the router';

    protected function needsRegistry(): bool
    {
        return false;
    }

    public function handle(Dockyard $dockyard): int
    {
        return $this->perform('Everything stopped', function () use ($dockyard) {
            $this->hold(OperationKey::teardown(), 'stopping everything');
            $results = $this->streaming('Stopping everything', fn (callable $output) => $dockyard->teardown($output));

            foreach ($results as $composeProject => $ok) {
                $this->components->twoColumnDetail($composeProject, $ok ? '<fg=green>stopped</>' : '<fg=red>failed</>');
            }

            $failed = array_keys(array_filter($results, fn (bool $ok) => ! $ok));

            if ($failed !== []) {
                throw new DockyardException('Could not stop :names. Check the log for details.', ['names' => implode(', ', $failed)]);
            }

            $this->components->info('Everything stopped: projects, add-ons and the router.');

            return 'All projects stopped';
        });
    }
}
