<?php

namespace App\Dockyard\Operations;

use App\Models\Addon;
use App\Models\Project;
use InvalidArgumentException;

/**
 * One operation to start and wait for (Operations::startInOrder()): its
 * key, the name of what it starts, which a failure names, its label and
 * the command its process runs.
 *
 * It is also the one place that knows which command runs each lifecycle
 * operation of a project, one service of it, an add-on, one database of it and
 * the router (projectCommand(), serviceCommand(), addonCommand(),
 * databaseCommand(), routerCommand()): the buttons of the app ask it too.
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
        return new self(OperationKey::router(), __('Router'), OperationLabel::StartingRouter, self::routerCommand(OperationLabel::StartingRouter));
    }

    /**
     * Start the add-on, as its «Start» button does.
     */
    public static function addon(Addon $addon): self
    {
        return new self(OperationKey::addon($addon->key), $addon->name, OperationLabel::Starting, self::addonCommand($addon->key, OperationLabel::Starting));
    }

    /**
     * Start the project without the user asking for it, so the services they
     * stopped by hand stay stopped (`dockyard:resume`).
     */
    public static function project(Project $project): self
    {
        return new self(OperationKey::project($project->slug), $project->name, OperationLabel::Starting, ['dockyard:resume', '--', $project->slug]);
    }

    /**
     * The command that starts, stops or restarts the project $slug.
     *
     * @return non-empty-list<string>
     *
     * @throws InvalidArgumentException when $label is none of those
     */
    public static function projectCommand(string $slug, OperationLabel $label): array
    {
        $command = match ($label) {
            OperationLabel::Starting => 'dockyard:up',
            OperationLabel::Stopping => 'dockyard:down',
            OperationLabel::Restarting => 'dockyard:restart',
            default => throw new InvalidArgumentException("[{$label->name}] is not a lifecycle operation of a project."),
        };

        return [$command, '--', $slug];
    }

    /**
     * The command that starts, stops or restarts $service of the project
     * $slug. It works on the project, so it is an operation of its key.
     *
     * @return non-empty-list<string>
     *
     * @throws InvalidArgumentException when $label is none of those
     */
    public static function serviceCommand(string $slug, string $service, OperationLabel $label): array
    {
        $action = match ($label) {
            OperationLabel::StartingService => 'start',
            OperationLabel::StoppingService => 'stop',
            OperationLabel::RestartingService => 'restart',
            default => throw new InvalidArgumentException("[{$label->name}] is not a lifecycle operation of a service."),
        };

        return ['dockyard:service', '--', $action, $service, $slug];
    }

    /**
     * The command that shares $services of the project $slug on the internet
     * through $provider. It works on the project, so it is an operation of
     * its key.
     *
     * @param  list<string>  $services
     * @return non-empty-list<string>
     */
    public static function shareCommand(string $slug, string $provider, array $services): array
    {
        return ['dockyard:share', "--provider={$provider}", ...array_map(fn (string $service) => "--service={$service}", $services), '--', 'start', $slug];
    }

    /**
     * The command that starts, stops, restarts, removes or resets the
     * add-on $key; applying changes to it restarts it.
     *
     * @param  list<string>  $options  such as --purge, for removing it
     * @return non-empty-list<string>
     *
     * @throws InvalidArgumentException when $label is none of those
     */
    public static function addonCommand(string $key, OperationLabel $label, array $options = []): array
    {
        $action = match ($label) {
            OperationLabel::Starting => 'up',
            OperationLabel::Stopping => 'down',
            OperationLabel::Restarting, OperationLabel::ApplyingChanges => 'restart',
            OperationLabel::Removing => 'remove',
            OperationLabel::ResettingData => 'reset',
            default => throw new InvalidArgumentException("[{$label->name}] is not a lifecycle operation of an add-on."),
        };

        return ['dockyard:addon', ...$options, '--', $action, $key];
    }

    /**
     * The command that creates or removes $database in the add-on $key. It
     * works on the add-on, so it is an operation of its key. $username, when
     * creating it, gets the rights in place of the add-on's own user.
     *
     * @return non-empty-list<string>
     *
     * @throws InvalidArgumentException when $label is none of those
     */
    public static function databaseCommand(string $key, string $database, OperationLabel $label, ?string $username = null): array
    {
        return match ($label) {
            OperationLabel::CreatingDatabase => ['dockyard:db', ...($username === null ? [] : ["--user={$username}"]), '--', 'create', $key, $database],
            OperationLabel::RemovingDatabase => ['dockyard:db', '--', 'remove', $key, $database],
            default => throw new InvalidArgumentException("[{$label->name}] is not an operation of a database."),
        };
    }

    /**
     * The command that starts, stops or recreates the router, or reloads
     * Caddy's configuration.
     *
     * @return non-empty-list<string>
     *
     * @throws InvalidArgumentException when $label is none of those
     */
    public static function routerCommand(OperationLabel $label): array
    {
        $action = match ($label) {
            OperationLabel::StartingRouter, OperationLabel::ApplyingRouterChanges => 'up',
            OperationLabel::StoppingRouter => 'down',
            OperationLabel::ReloadingCaddyConfiguration => 'sync',
            default => throw new InvalidArgumentException("[{$label->name}] is not a lifecycle operation of the router."),
        };

        return ['dockyard:router', $action];
    }
}
