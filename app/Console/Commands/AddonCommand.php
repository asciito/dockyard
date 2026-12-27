<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ConfirmsDestructiveActions;
use App\Console\Commands\Concerns\ReadsPortOption;
use App\Console\Summary;
use App\Dockyard\Addons\AddonType;
use App\Dockyard\Addons\DatabaseLogin;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\ConnectionDetails;
use App\Models\Addon;

/**
 * Add-ons: `list`, `show`, `create`, `up`, `down`, `restart`, `reset` and
 * `remove` (`list` when none is given), with the aliases `ls`, `add`,
 * `start`, `stop` and `rm`. With `create` the argument is the type;
 * otherwise, the add-on's key or name. `up`, `down` and `restart` take
 * several; the rest refuse more than one. `reset` and `remove --purge`
 * delete data and ask first.
 */
class AddonCommand extends DockyardCommand
{
    use ConfirmsDestructiveActions;
    use ReadsPortOption;

    protected $signature = 'dockyard:addon
        {action=list : list, show, create, up, down, restart, reset or remove}
        {addon?* : Add-on name, or several with up, down and restart; with create, its type (mysql, mariadb, postgres, redis, rustfs or mailpit)}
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
        $names = $this->distinctNames();

        return $this->dispatchAction([
            'list|ls' => ['Add-ons listed', fn () => $this->list($dockyard)],
            'show' => ['Add-on shown', fn () => $this->show($dockyard)],
            'create|add' => ['Add-on created', fn () => $this->create($dockyard)],
            'up|start' => ['Add-on started', fn (string $name) => $this->start($dockyard, $name), $names],
            'down|stop' => ['Add-on stopped', fn (string $name) => $this->stop($dockyard, $name), $names],
            'restart' => ['Add-on restarted', fn (string $name) => $this->restart($dockyard, $name), $names],
            'reset' => ['Add-on data reset', fn () => $this->reset($dockyard)],
            'remove|rm' => ['Add-on removed', fn () => $this->remove($dockyard)],
        ]);
    }

    private function list(Dockyard $dockyard): void
    {
        $this->refuseSeveralNames();

        $addons = $dockyard->addons();
        $rows = $addons->map(fn (Addon $addon) => [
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

        $this->table(['Name', 'Type', 'Version', 'Ports', 'State'], $addons->map(fn (Addon $addon) => [
            $addon->name, $addon->type->value, $addon->version, implode(', ', array_map(fn ($port) => "127.0.0.1:{$port}", $addon->ports)), $this->describedState($dockyard->addonStatus($addon)),
        ]));
    }

    /**
     * How to connect to the add-on: from other containers and from the Mac,
     * with its credentials in clear and the `.env` block of each and, in a
     * database, as its administrator and to each database created in it.
     */
    private function show(Dockyard $dockyard): void
    {
        $addon = $this->addon();
        $fromContainers = $dockyard->addonConnection($addon);
        $fromMac = $dockyard->addonConnectionFromMac($addon);
        $web = $dockyard->addonWebUrl($addon);
        $credentials = array_intersect_key($addon->credentials ?? [], $addon->type->connectionFields());
        $administrator = $dockyard->addonAdministrator($addon);
        $databases = $dockyard->addonDatabases($addon)->reject->isInitial()->map->login()->values();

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
                'administrator' => $administrator === null ? null : $this->loginJson($dockyard, $addon, $administrator),
                'databases' => $databases->map(fn (DatabaseLogin $login) => $this->loginJson($dockyard, $addon, $login)),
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

        if ($administrator !== null) {
            $this->showLogin($dockyard, $addon, 'Administrator (every right on every database)', $administrator);
        }

        foreach ($databases as $login) {
            $this->showLogin($dockyard, $addon, "Database {$login->database}", $login);
        }
    }

    private function showLogin(Dockyard $dockyard, Addon $addon, string $title, DatabaseLogin $login): void
    {
        $this->newLine();
        $this->line("  <fg=yellow>{$title}</>");
        $this->components->twoColumnDetail('User', $login->username);
        $this->components->twoColumnDetail('Password', $login->password);
        $this->components->twoColumnDetail('URL from containers', (string) $dockyard->addonConnection($addon, $login)->url);
        $this->components->twoColumnDetail('URL from your Mac', (string) $dockyard->addonConnectionFromMac($addon, $login)->url);
    }

    /**
     * @return array{database: string, username: string, password: string, network_url: string|null, mac_url: string|null}
     */
    private function loginJson(Dockyard $dockyard, Addon $addon, DatabaseLogin $login): array
    {
        return [
            'database' => $login->database,
            'username' => $login->username,
            'password' => $login->password,
            'network_url' => $dockyard->addonConnection($addon, $login)->url,
            'mac_url' => $dockyard->addonConnectionFromMac($addon, $login)->url,
        ];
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

    private function start(Dockyard $dockyard, string $name): string
    {
        return $this->changeHeld(
            fn () => $this->holdAddon($this->findAddon($name)),
            'Starting :name',
            fn (Addon $addon, callable $output) => $dockyard->startAddon($addon->key, $output),
            function (Addon $addon) {
                $this->components->info("{$addon->name} is running on 127.0.0.1:{$addon->mainPort()}.");

                return "{$addon->name} is running";
            },
        );
    }

    private function stop(Dockyard $dockyard, string $name): Summary
    {
        return $this->changeHeld(
            fn () => $this->holdAddon($this->findAddon($name)),
            'Stopping :name',
            fn (Addon $addon, callable $output) => $dockyard->stopAddon($addon->key, $output),
            fn (Addon $addon) => new Summary("{$addon->name} stopped"),
        );
    }

    private function restart(Dockyard $dockyard, string $name): string
    {
        return $this->changeHeld(
            fn () => $this->holdAddon($this->findAddon($name)),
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
        $this->refuseSeveralNames();

        $type = AddonType::tryFrom($this->names()[0])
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
     * The names in the `addon` argument, as given; an empty one when there
     * is none, which is no add-on's.
     *
     * @return non-empty-list<string>
     */
    private function names(): array
    {
        return array_values((array) $this->argument('addon')) ?: [''];
    }

    /**
     * The names in the `addon` argument, without those that mean an add-on
     * already named, by its key or by its name.
     *
     * @return non-empty-list<string>
     */
    private function distinctNames(): array
    {
        $names = [];

        foreach ($this->names() as $name) {
            $names[$this->addonCalled($name)->key ?? $name] ??= $name;
        }

        return array_values($names);
    }

    /**
     * Refuse more than one name, in the actions that take one at most.
     *
     * @throws DockyardException when there are several
     */
    private function refuseSeveralNames(): void
    {
        if (count($this->names()) > 1) {
            throw new DockyardException('`addon :action` does not take several names: only up, down and restart do.', ['action' => (string) $this->argument('action')]);
        }
    }

    /**
     * The one add-on the `addon` argument names.
     */
    private function addon(): Addon
    {
        $this->refuseSeveralNames();

        return $this->findAddon($this->names()[0]);
    }

    /**
     * $addon, kept off the app and other commands while this command
     * changes it.
     */
    private function holdAddon(Addon $addon): Addon
    {
        $this->hold(OperationKey::addon($addon->key), $addon->name);

        return $addon;
    }
}
