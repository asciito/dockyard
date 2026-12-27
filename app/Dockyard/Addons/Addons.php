<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Support\ConnectionDetails;
use App\Dockyard\Support\ContainerStatus;
use App\Models\Addon;
use App\Models\AddonDatabase;
use Illuminate\Support\Collection;
use SensitiveParameter;

/**
 * Entry point for add-ons: each one is its own Compose project
 * (`dockyard-addon-<key>`) with a named data volume, attached to the shared
 * network under its name, so any project on that network (registered with
 * Dockyard or not) reaches it as `<name>:<port>`. Its ports are also published
 * on 127.0.0.1 for tools running on the Mac, and web UIs (RustFS console,
 * Mailpit) are served by the router at <name>.localhost.
 */
class Addons
{
    public function __construct(
        private readonly AddonLifecycle $lifecycle,
        private readonly AddonAllocator $allocator,
        private readonly AddonCompose $compose,
        private readonly AddonConnection $connections,
        private readonly AddonDatabases $databases,
    ) {}

    /** @return Collection<string, Addon> */
    public function all(): Collection
    {
        return Addon::allByName();
    }

    public function find(string $key): ?Addon
    {
        return Addon::findByKey($key);
    }

    public function findByName(string $name): ?Addon
    {
        return Addon::findByName($name);
    }

    /**
     * The name create() would give the add-on, checked without asking Docker,
     * with its version and main port.
     *
     * @throws DockyardException when the name is taken or reserved, the version is not an image tag, or the port is taken
     */
    public function assertCanCreate(AddonType $type, ?string $name = null, ?string $version = null, ?int $port = null): string
    {
        return $this->lifecycle->assertCanCreate($type, $name, $version, $port);
    }

    /**
     * @param  array<string, int>  $ports  host port by role; missing roles get a free one
     * @param  array<string, string>  $credentials  missing fields get defaults (random passwords)
     */
    public function create(AddonType $type, ?string $name = null, ?string $version = null, array $ports = [], array $credentials = []): Addon
    {
        return $this->lifecycle->create($type, $name, $version, $ports, $credentials);
    }

    /**
     * Change the name, version, ports or credentials. The compose file is
     * rewritten; a running add-on picks the changes up when it restarts.
     *
     * @param  array{name?: string, version?: string, ports?: array<string, int>, credentials?: array<string, string>}  $attributes
     */
    public function update(string $key, array $attributes): Addon
    {
        return $this->lifecycle->update($key, $attributes);
    }

    /**
     * Mark the add-on to start when Dockyard opens, or unmark it. It only
     * writes the registry, so it is not slow.
     */
    public function startOnLaunch(string $key, bool $enabled = true): Addon
    {
        $addon = Addon::findByKeyOrFail($key);
        $addon->update(['start_on_launch' => $enabled]);

        return $addon;
    }

    public function start(string $key, ?callable $output = null): Addon
    {
        return $this->lifecycle->start($key, $output);
    }

    public function stop(string $key, ?callable $output = null): Addon
    {
        return $this->lifecycle->stop($key, $output);
    }

    public function restart(string $key, ?callable $output = null): Addon
    {
        return $this->lifecycle->restart($key, $output);
    }

    /**
     * Delete the data volume and start again from an empty one: the
     * credentials in Dockyard are applied to the new database, and the
     * databases Dockyard created in it are forgotten with their data.
     */
    public function reset(string $key, ?callable $output = null): Addon
    {
        return $this->lifecycle->reset($key, $output);
    }

    /**
     * Stop the add-on and forget it. Its data volume is kept.
     */
    public function remove(string $key, ?callable $output = null): void
    {
        $this->lifecycle->remove($key, $output);
    }

    /**
     * Like remove(), and the data volume is deleted too.
     */
    public function purge(string $key, ?callable $output = null): void
    {
        $this->lifecycle->purge($key, $output);
    }

    public function status(Addon $addon): ContainerStatus
    {
        return $this->lifecycle->status($addon);
    }

    public function logs(Addon $addon, int $lines = 300): string
    {
        return $this->lifecycle->logs($addon, $lines);
    }

    /**
     * How to connect from other containers on the shared network, as $login
     * instead of the add-on's own user when given.
     */
    public function connection(Addon $addon, ?DatabaseLogin $login = null): ConnectionDetails
    {
        return $this->connections->connection($addon, $login);
    }

    /**
     * How to connect from the Mac itself, through the published port, as
     * $login instead of the add-on's own user when given.
     */
    public function connectionFromMac(Addon $addon, ?DatabaseLogin $login = null): ConnectionDetails
    {
        return $this->connections->connectionFromMac($addon, $login);
    }

    public function clientUrl(Addon $addon, DatabaseClient $client, ?DatabaseLogin $login = null): ?string
    {
        return $this->connections->clientUrl($addon, $client, $login);
    }

    /**
     * The database an add-on starts with and the ones Dockyard created in
     * it; none when it is not a database.
     *
     * @return Collection<int, AddonDatabase>
     */
    public function databases(Addon $addon): Collection
    {
        return $this->databases->all($addon);
    }

    /**
     * Refuse what createDatabase() would refuse without asking the server.
     *
     * @throws DockyardException
     */
    public function assertCanCreateDatabase(string $key, string $database, ?string $username = null, #[SensitiveParameter] ?string $password = null): void
    {
        $this->databases->assertCanCreate($key, $database, $username, $password);
    }

    public function createDatabase(string $key, string $database, ?string $username = null, #[SensitiveParameter] ?string $password = null): AddonDatabase
    {
        return $this->databases->create($key, $database, $username, $password);
    }

    /**
     * The database removeDatabase() would remove.
     *
     * @throws DockyardException when it would refuse
     */
    public function assertCanRemoveDatabase(string $key, string $database): AddonDatabase
    {
        return $this->databases->assertCanRemove($key, $database);
    }

    /**
     * Whether removing the database removes its user too.
     */
    public function removesDatabaseUser(AddonDatabase $database): bool
    {
        return $this->databases->removesUser($database);
    }

    public function removeDatabase(string $key, string $database): void
    {
        $this->databases->remove($key, $database);
    }

    public function webUrl(Addon $addon): ?string
    {
        return $this->connections->webUrl($addon);
    }

    /**
     * Rewrite every add-on's compose and site (e.g. after the published
     * ports changed). Returns whether a site changed.
     */
    public function sync(): bool
    {
        return $this->compose->sync();
    }

    /** @return list<string> Compose projects of every add-on */
    public function composeProjectNames(): array
    {
        return Addon::all()->map->composeProjectName()->values()->all();
    }

    /**
     * The type's name (`mysql`), or the first free `mysql-1`, `mysql-2`…
     */
    public function suggestName(AddonType $type): string
    {
        return $this->allocator->suggestName($type);
    }

    public function suggestPort(int $port, ?Addon $addon = null, ?string $role = null): int
    {
        return $this->allocator->suggestPort($port, $addon, $role);
    }
}
