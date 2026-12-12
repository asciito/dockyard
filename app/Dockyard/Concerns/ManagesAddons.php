<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Support\ConnectionDetails;
use App\Dockyard\Support\ContainerStatus;
use App\Models\Addon;
use Illuminate\Support\Collection;

/**
 * Dockyard's API for add-ons (databases, caches, S3 and mail). Only Dockyard
 * uses it: it calls Dockyard's collaborators.
 */
trait ManagesAddons
{
    /** @return Collection<string, Addon> */
    public function addons(): Collection
    {
        return $this->addons->all();
    }

    public function addon(string $key): ?Addon
    {
        return $this->addons->find($key);
    }

    /**
     * The add-on with that name (its host on the shared network), whatever its key.
     */
    public function addonNamed(string $name): ?Addon
    {
        return $this->addons->findByName($name);
    }

    /**
     * The name createAddon() would give the add-on, checked without asking
     * Docker with its version and main port: what the app checks before
     * creating it in the background.
     *
     * @throws DockyardException when the name is taken or reserved, the version is not an image tag, or the port is taken
     */
    public function assertCanCreateAddon(AddonType $type, ?string $name = null, ?string $version = null, ?int $port = null): string
    {
        return $this->addons->assertCanCreate($type, $name, $version, $port);
    }

    /**
     * @param  array<string, int>  $ports  host port by role; missing roles get a free one
     * @param  array<string, string>  $credentials  missing fields get defaults (random passwords)
     */
    #[Slow]
    public function createAddon(AddonType $type, ?string $name = null, ?string $version = null, array $ports = [], array $credentials = []): Addon
    {
        return $this->addons->create($type, $name, $version, $ports, $credentials);
    }

    /**
     * Change the name, version, ports or credentials. The compose file is
     * rewritten; a running add-on picks the changes up when it restarts.
     *
     * @param  array{name?: string, version?: string, ports?: array<string, int>, credentials?: array<string, string>}  $attributes
     */
    public function updateAddon(string $key, array $attributes): Addon
    {
        return $this->addons->update($key, $attributes);
    }

    /**
     * Mark the add-on to start when Dockyard opens, or unmark it. It only
     * writes the registry, so it is not slow.
     */
    public function startAddonOnLaunch(string $key, bool $enabled = true): Addon
    {
        return $this->addons->startOnLaunch($key, $enabled);
    }

    #[Slow]
    public function startAddon(string $key, ?callable $output = null): Addon
    {
        return $this->addons->start($key, $output);
    }

    #[Slow]
    public function stopAddon(string $key, ?callable $output = null): Addon
    {
        return $this->addons->stop($key, $output);
    }

    #[Slow]
    public function restartAddon(string $key, ?callable $output = null): Addon
    {
        return $this->addons->restart($key, $output);
    }

    /**
     * Delete the data volume and start again from an empty one: the
     * credentials in Dockyard are applied to the new database.
     */
    #[Slow]
    public function resetAddon(string $key, ?callable $output = null): Addon
    {
        return $this->addons->reset($key, $output);
    }

    /**
     * Stop the add-on and forget it. Its data volume is kept.
     */
    #[Slow]
    public function removeAddon(string $key, ?callable $output = null): void
    {
        $this->addons->remove($key, $output);
    }

    /**
     * Like removeAddon(), and the data volume is deleted too.
     */
    #[Slow]
    public function purgeAddon(string $key, ?callable $output = null): void
    {
        $this->addons->purge($key, $output);
    }

    /**
     * Whether the add-on runs; unknown when Docker does not answer.
     */
    public function addonStatus(Addon $addon): ContainerStatus
    {
        return $this->addons->status($addon);
    }

    public function addonLogs(Addon $addon, int $lines = 300): string
    {
        return $this->addons->logs($addon, $lines);
    }

    /**
     * How to connect from other containers on the shared network.
     */
    public function addonConnection(Addon $addon): ConnectionDetails
    {
        return $this->addons->connection($addon);
    }

    /**
     * How to connect from the Mac itself, through the published port.
     */
    public function addonConnectionFromMac(Addon $addon): ConnectionDetails
    {
        return $this->addons->connectionFromMac($addon);
    }

    /**
     * The add-on's web console (RustFS, Mailpit), served by the router.
     */
    public function addonWebUrl(Addon $addon): ?string
    {
        return $this->addons->webUrl($addon);
    }

    /**
     * The Compose YAML that puts a project's service on the shared network,
     * where the add-ons are.
     */
    public function networkJoinSnippet(): string
    {
        $network = $this->sharedNetwork();

        return "services:\n  app:\n    networks: [default, {$network}]\n\nnetworks:\n  {$network}:\n    external: true";
    }

    /**
     * The type's name (`mysql`), or the first free `mysql-1`, `mysql-2`…
     */
    public function suggestAddonName(AddonType $type): string
    {
        return $this->addons->suggestName($type);
    }

    /**
     * The first port from $port up to 65535 that Dockyard does not use and
     * nothing on this Mac listens on.
     *
     * @throws DockyardException when every one of them is taken
     */
    public function suggestAddonPort(int $port, ?Addon $addon = null, ?string $role = null): int
    {
        return $this->addons->suggestPort($port, $addon, $role);
    }
}
