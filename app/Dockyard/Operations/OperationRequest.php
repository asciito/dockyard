<?php

namespace App\Dockyard\Operations;

use App\Models\Addon;
use App\Models\Project;

/**
 * One operation to start and wait for (Operations::startInOrder()): its
 * key, the name of what it starts, which a failure names, its label and
 * the command its process runs.
 */
final readonly class OperationRequest
{
    /**
     * @param  non-empty-list<string>  $command
     */
    public function __construct(
        public OperationKey $key,
        public string $name,
        public OperationLabel $label,
        public array $command,
    ) {}

    /**
     * Start the router, as its «Start» button does.
     */
    public static function router(): self
    {
        return new self(OperationKey::router(), __('Router'), OperationLabel::StartingRouter, ['dockyard:router', 'up']);
    }

    /**
     * Start the add-on, as its «Start» button does.
     */
    public static function addon(Addon $addon): self
    {
        return new self(OperationKey::addon($addon->key), $addon->name, OperationLabel::Starting, ['dockyard:addon', '--', 'up', $addon->key]);
    }

    /**
     * Start the project, as its «Start» button does.
     */
    public static function project(Project $project): self
    {
        return new self(OperationKey::project($project->slug), $project->name, OperationLabel::Starting, ['dockyard:up', '--', $project->slug]);
    }
}
