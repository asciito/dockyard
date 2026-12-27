<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ConfirmsDestructiveActions;
use App\Console\Commands\Concerns\ReadsPortOption;
use App\Console\Summary;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\ConnectionDetails;
use App\Dockyard\Support\RunState;
use App\Models\Addon;

/**
 * Add-ons: `list`, `show`, `create`, `up`, `down`, `restart`, `reset` and
 * `remove` (`list` when none is given), with the aliases `ls`, `add`,
 * `start`, `stop` and `rm`. With `create` the argument is the type;
 * otherwise, the add-on's key or name. `reset` and `remove --purge` delete
 * data and ask first.
 */
class AddonCommand extends DockyardCommand
{
    use ConfirmsDestructiveActions;
    use ReadsPortOption;

    protected $signature = 'dockyard:addon
        {action=list : list, show, create, up, down, restart, reset or remove}
        {addon? : Add-on name; with create, its type (mysql, mariadb, postgres, redis, rustfs or mailpit)}
        {--name= : With create, the name of the add-on (its host on the shared network)}
        {--tag= : With create, the image tag}
        {--port= : With create, the port on 127.0.0.1}
        {--start : With create, start the add-on once created}
        {--purge : With remove, also delete the data volume}
        {--force : With reset or remove --purge, do not ask before deleting the data}
        {--json : With list or show, print JSON}';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Manage database, cache, S3 and mail add-ons';

    public function handle(Dockyard $dockyard): int
    {
        return $this->dispatchAction([
            'list|ls' => ['Add-ons listed', fn () => $this->list($dockyard)],
            'show' => ['Add-on shown', fn () => $this->show($dockyard)],
            'create|add' => ['Add-on created', fn () => $this->create($dockyard)],
            'up|start' => ['Add-on started', fn () => $this->start($dockyard)],
            'down|stop' => ['Add-on stopped', fn () => $this->stop($dockyard)],
            'restart' => ['Add-on restarted', fn () => $this->restart($dockyard)],
            'reset' => ['Add-on data reset', fn () => $this->reset($dockyard)],
            'remove|rm' => ['Add-on removed', fn () => $this->remove($dockyard)],
        ]);
    }

    private function list(Dockyard $dockyard): void
    {
        $rows = $dockyard->addons()->map(fn (Addon $addon) => [
            'name' => $addon->name,
            'type' => $addon->type->value,
            'version' => $addon->version,
            'ports' => $addon->ports,
            'state' => $dockyard->addonStatus($addon)->state->value,
            'start_on_launch' => $addon->start_on_launch,
        ])->values();

        if ($this->wantsJson()) {
            $this->json($rows);

            return;
        }

        if ($rows->isEmpty()) {
            $this->components->info('No add-ons yet. Create one with `dockyard addon create <type>`.');

            return;
        }

        $this->table(['Name', 'Type', 'Version', 'Ports', 'State'], $rows->map(fn (array $row) => [
            $row['name'], $row['type'], $row['version'], implode(', ', array_map(fn ($port) => "127.0.0.1:{$port}", $row['ports'])), $this->coloredState(RunState::from($row['state'])),
        ]));
    }

    /**
     * How to connect to the add-on, as its Connection tab shows it: from
     * other containers and from the Mac, with its credentials in clear and
     * the `.env` block of each.
     */
    private function show(Dockyard $dockyard): void
    {
        $addon = $this->addon();
        $fromContainers = $dockyard->addonConnection($addon);
        $fromMac = $dockyard->addonConnectionFromMac($addon);
        $web = $dockyard->addonWebUrl($addon);
        $credentials = array_intersect_key($addon->credentials ?? [], $addon->type->connectionFields());

        if ($this->wantsJson()) {
            $this->json([
                'name' => $addon->name,
                'type' => $addon->type->value,
                'version' => $addon->version,
                'state' => $dockyard->addonStatus($addon)->state->value,
                'credentials' => $credentials,
                'web' => $web,
                'network' => $this->connectionJson($fromContainers),
                'mac' => $this->connectionJson($fromMac),
            ]);

            return;
        }

        $this->components->twoColumnDetail("<options=bold>{$addon->name}</> ({$addon->type->label()} {$addon->version})", $this->coloredState($dockyard->addonStatus($addon)->state));

        foreach ($addon->type->connectionFields() as $field => $label) {
            $this->components->twoColumnDetail($label, (string) $credentials[$field]);
        }

        if ($web !== null) {
            $this->components->twoColumnDetail($addon->type->portLabels()['web'], $web);
        }

        $this->showConnection("From containers (the {$dockyard->sharedNetwork()} network)", $fromContainers);
        $this->showConnection('From your Mac (127.0.0.1 only)', $fromMac);
    }

    private function showConnection(string $title, ConnectionDetails $connection): void
    {
        $this->newLine();
        $this->line("  <fg=yellow>{$title}</>");
        $this->components->twoColumnDetail('Host', $connection->host);
        $this->components->twoColumnDetail('Port', (string) $connection->port);

        if ($connection->url !== null) {
            $this->components->twoColumnDetail('URL', $connection->url);
        }

        $this->newLine();
        $this->line($connection->dotenv());
    }

    /**
     * @return array{host: string, port: int, url: string|null, env: array<string, string>}
     */
    private function connectionJson(ConnectionDetails $connection): array
    {
        return ['host' => $connection->host, 'port' => $connection->port, 'url' => $connection->url, 'env' => $connection->variables];
    }

    private function start(Dockyard $dockyard): string
    {
        return $this->changeHeld(
            $this->holdAddon(...),
            'Starting :name',
            fn (Addon $addon, callable $output) => $dockyard->startAddon($addon->key, $output),
            function (Addon $addon) {
                $this->components->info("{$addon->name} is running on 127.0.0.1:{$addon->mainPort()}.");

                return "{$addon->name} is running";
            },
        );
    }

    private function stop(Dockyard $dockyard): Summary
    {
        return $this->changeHeld(
            $this->holdAddon(...),
            'Stopping :name',
            fn (Addon $addon, callable $output) => $dockyard->stopAddon($addon->key, $output),
            fn (Addon $addon) => new Summary("{$addon->name} stopped"),
        );
    }

    private function restart(Dockyard $dockyard): string
    {
        return $this->changeHeld(
            $this->holdAddon(...),
            'Restarting :name',
            fn (Addon $addon, callable $output) => $dockyard->restartAddon($addon->key, $output),
            function (Addon $addon) {
                $this->components->info("{$addon->name} restarted on 127.0.0.1:{$addon->mainPort()}.");

                return "{$addon->name} restarted";
            },
        );
    }

    private function create(Dockyard $dockyard): string
    {
        $type = AddonType::tryFrom((string) $this->argument('addon'))
            ?? throw new DockyardException('Choose a type: :types.', ['types' => implode(', ', array_column(AddonType::cases(), 'value'))]);

        $port = $this->portOption();
        $name = $dockyard->assertCanCreateAddon($type, $this->option('name'), $this->option('tag'));

        // Its key is only known once it is created: until then it goes by its name, as in the app.
        $this->hold(OperationKey::addon($name), $name);

        $addon = $dockyard->createAddon($type, $name, $this->option('tag'), $port !== null ? ['main' => $port] : []);
        $this->components->info("Created {$addon->name} ({$type->label()}) on 127.0.0.1:{$addon->mainPort()}");

        if ($this->option('start')) {
            $this->streaming("Starting {$addon->name}", fn (callable $output) => $dockyard->startAddon($addon->key, $output));
            $this->components->info("{$addon->name} is running.");
        }

        return "{$addon->name} created";
    }

    private function reset(Dockyard $dockyard): string|Summary
    {
        $addon = $this->addon();

        if (! $this->confirmDestructive("Resetting {$addon->name} deletes its data volume and starts it again empty.", "Delete the data of {$addon->name}?")) {
            return $this->nothingWas('deleted');
        }

        $this->holdAddon($addon);

        $addon = $this->streaming("Resetting the data of {$addon->name}", fn (callable $output) => $dockyard->resetAddon($addon->key, $output));
        $this->components->info("{$addon->name} started again with empty data.");

        return "{$addon->name} started with empty data";
    }

    private function remove(Dockyard $dockyard): string|Summary
    {
        $addon = $this->addon();

        if ($this->option('purge')) {
            if (! $this->confirmDestructive("Removing {$addon->name} with --purge also deletes its data volume.", "Remove {$addon->name} and delete its data?")) {
                return $this->nothingWas('deleted');
            }

            $this->holdAddon($addon);
            $this->streaming("Removing {$addon->name}", fn (callable $output) => $dockyard->purgeAddon($addon->key, $output));
            $this->components->info("{$addon->name} removed, with its data.");

            return "{$addon->name} removed with its data";
        }

        $this->holdAddon($addon);
        $this->streaming("Removing {$addon->name}", fn (callable $output) => $dockyard->removeAddon($addon->key, $output));
        $this->components->info("{$addon->name} removed. Its data volume stays: remove it with --purge.");

        return "{$addon->name} removed";
    }

    /**
     * The add-on named by the `addon` argument.
     */
    private function addon(): Addon
    {
        return $this->findAddon((string) $this->argument('addon'));
    }

    /**
     * The add-on this command changes ($addon, else the one named by the
     * `addon` argument), kept off the app and other commands until this
     * command ends.
     */
    private function holdAddon(?Addon $addon = null): Addon
    {
        $addon ??= $this->addon();
        $this->hold(OperationKey::addon($addon->key), $addon->name);

        return $addon;
    }
}
