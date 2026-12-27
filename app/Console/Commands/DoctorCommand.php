<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Environment\Check;
use App\Dockyard\Environment\CheckStatus;
use App\Dockyard\Runtime\RuntimeMode;

/**
 * Whether this Mac has what Dockyard needs: the same checks as the setup
 * assistant and Settings, with the mode and the state of the Dockyard
 * machine, and the stubs the user edited and the services that run Node
 * as root, when there are any. It only reads: what fails is fixed from the
 * app. It exits with 1 when something Dockyard cannot work without fails;
 * warnings leave it at 0.
 */
class DoctorCommand extends DockyardCommand
{
    protected $signature = 'dockyard:doctor
        {--json : Print JSON}';

    protected $description = 'Check whether this Mac has what Dockyard needs, without changing anything';

    /**
     * The checks read the system, not the registry.
     */
    protected function needsRegistry(): bool
    {
        return false;
    }

    public function handle(Dockyard $dockyard): int
    {
        $blocked = false;

        $result = $this->perform('Environment checked', function () use ($dockyard, &$blocked) {
            $mode = $dockyard->runtimeMode();
            $machine = $mode === RuntimeMode::Managed ? $dockyard->machineStatus() : null;
            $checks = $dockyard->environmentChecks($mode);
            $editedStubs = $dockyard->editedStubs();
            $nodeAsRoot = $dockyard->projectsWithNodeAsRoot();
            $blocked = array_filter($checks, fn (Check $check) => $check->blocks()) !== [];

            if ($this->wantsJson()) {
                $this->json([
                    'mode' => $mode->value,
                    'machine' => $machine === null ? null : [
                        'state' => $machine->state->value,
                        'cpus' => $machine->resources?->cpus,
                        'memory' => $machine->resources?->memory,
                        'disk' => $machine->resources?->disk,
                    ],
                    'ready' => ! $blocked,
                    'checks' => array_map(fn (Check $check) => [
                        'id' => $check->id->value,
                        'title' => $check->id->title()->english(),
                        'status' => $check->status->value,
                        'explanation' => $check->explanation->english(),
                        'fix' => $check->fix?->value,
                    ], $checks),
                    'edited_stubs' => $editedStubs,
                    'node_as_root' => $nodeAsRoot,
                ]);

                return;
            }

            $this->components->twoColumnDetail('<options=bold>Mode</>', $this->describedMode($mode));

            if ($machine !== null) {
                $this->components->twoColumnDetail('<options=bold>Machine</>', $this->coloredState($machine->state));
            }

            $this->newLine();

            foreach ($checks as $check) {
                $this->showCheck($check);
            }

            $this->newLine();

            if ($editedStubs !== []) {
                $this->components->warn('You edited these stubs, so they differ from the ones this version of Dockyard ships and are not updated. Delete one to get the original back.');
                $this->components->bulletList($editedStubs);
            }

            if ($nodeAsRoot !== []) {
                $this->components->warn('These services run Node as root in the project folder, so `dockyard npm` and `dockyard composer` may lack permission while they run. Unless they need root, add `user:` to them with the ids of your user (`id -u` and `id -g`).');
                $this->components->bulletList(array_map(fn (array $project) => "{$project['project']}: ".implode(', ', $project['services']), $nodeAsRoot));
            }

            if ($blocked) {
                $this->components->error('Dockyard lacks something it needs. Open Dockyard to fix it: Settings → Environment.');
            } else {
                $this->components->info('Dockyard has everything it needs.');
            }
        });

        return $result === self::SUCCESS && $blocked ? self::FAILURE : $result;
    }

    private function showCheck(Check $check): void
    {
        [$mark, $color] = match ($check->status) {
            CheckStatus::Passed => ['✓', 'green'],
            CheckStatus::Warning => ['!', 'yellow'],
            CheckStatus::Failed => ['✗', 'red'],
            CheckStatus::NotApplicable => ['–', 'gray'],
        };

        $explanation = str_replace("\n", ' ', $check->explanation->english());

        $this->components->twoColumnDetail(
            "<fg={$color}>{$mark}</> {$check->id->title()->english()}",
            $check->status === CheckStatus::NotApplicable ? "<fg=gray>{$explanation}</>" : $explanation,
        );
    }
}
