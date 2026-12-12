<?php

namespace App\Console\Commands;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;

/**
 * Cancels the operation running on a project, or on an add-on with --addon:
 * ends its process and what it started, and marks it cancelled. What it
 * already did is not undone.
 */
class CancelCommand extends DockyardCommand
{
    protected $signature = 'dockyard:cancel
        {--addon= : Cancel the operation of this add-on instead}';

    protected array $sharedParameters = ['slug', 'cwd'];

    protected $description = 'Cancel the operation running on a project or an add-on';

    public function handle(Operations $operations): int
    {
        return $this->perform('Operation cancelled', function () use ($operations) {
            [$key, $name] = $this->subject();
            $label = $operations->state($key)->label->value ?? 'the operation';

            if (! $operations->cancel($key)) {
                throw new DockyardException('Nothing is running on :name.', ['name' => $name]);
            }

            $this->components->info("Cancelled \"{$label}\" on {$name}. What it did so far stays as it is.");
        });
    }

    /**
     * The key of the operation to cancel and the name of what it acts on:
     * the add-on given with --addon, else the project.
     *
     * @return array{OperationKey, string}
     */
    private function subject(): array
    {
        $name = $this->option('addon');

        if ($name === null) {
            $project = $this->project();

            return [OperationKey::project($project->slug), $project->name];
        }

        $addon = $this->findAddon($name);

        return [OperationKey::addon($addon->key), $addon->name];
    }
}
