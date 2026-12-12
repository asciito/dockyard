<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Settings;
use App\Dockyard\Support\FreeName;
use App\Models\Addon;
use App\Models\Project;

/**
 * Picks the name, key and host ports of an add-on, and knows which ones are
 * taken. Names are hosts on the shared network, so they must not match
 * another add-on or a project; ports are published on the Mac.
 */
final class AddonAllocator
{
    private const LAST_PORT = 65535;

    public function __construct(
        private readonly Docker $docker,
        private readonly Host $host,
        private readonly Settings $settings,
    ) {}

    /**
     * The type's name (`mysql`), or the first free `mysql-1`, `mysql-2`…
     */
    public function suggestName(AddonType $type): string
    {
        return FreeName::first($type->value, fn (string $name) => $this->nameTaken($name));
    }

    /**
     * The key names the Compose project and the data volume, so it must not
     * match another add-on, nor a volume or containers left behind by one that
     * was removed: a new database would otherwise start on old data, with
     * credentials it never created. When Docker does not answer there is
     * no telling, so no add-on is created.
     *
     * @throws DockyardException when Docker does not answer
     */
    public function freeKey(string $name): string
    {
        try {
            $volumes = $this->docker->volumes();
            $composeProjects = array_keys($this->docker->containersByComposeProjectOrFail());
        } catch (DockyardException $e) {
            throw new DockyardException('Docker is not answering, so Dockyard cannot check that the add-on would not start on the data of a removed one. Start Docker and try again.', previous: $e);
        }

        $taken = fn (string $key) => Addon::query()->where('key', $key)->exists()
            || in_array(Addon::volumeFor($key), $volumes, true)
            || in_array(Addon::composeProjectNameFor($key), $composeProjects, true);

        return FreeName::first($name, $taken);
    }

    /**
     * The first port from $port up to the last TCP port that Dockyard does
     * not use and nothing on this Mac listens on.
     *
     * @throws DockyardException when every one of them is taken
     */
    public function suggestPort(int $port, ?Addon $addon = null, ?string $role = null): int
    {
        for ($candidate = $port; $candidate <= self::LAST_PORT; $candidate++) {
            if (! $this->portTaken($candidate, $addon, $role) && ! $this->host->portInUse($candidate)) {
                return $candidate;
            }
        }

        throw new DockyardException('Every port from :port to :last is taken, so Dockyard cannot suggest one. Choose another port.', ['port' => $port, 'last' => self::LAST_PORT]);
    }

    /**
     * Whether another add-on or a project uses $name: names are hosts on the
     * shared network, so add-ons and projects share them.
     */
    public function nameTaken(string $name, ?Addon $except = null): bool
    {
        $addon = Addon::findByName($name);

        return ($addon !== null && $addon->key !== $except?->key) || Project::isRegistered($name);
    }

    /**
     * Ports of the router, of other add-ons, and of the add-on's other roles.
     */
    public function portTaken(int $port, ?Addon $addon, ?string $role = null): bool
    {
        if (in_array($port, $this->settings->routerPorts(), true)) {
            return true;
        }

        $others = Addon::all()
            ->reject(fn (Addon $other) => $other->key === $addon?->key)
            ->flatMap(fn (Addon $other) => array_values($other->ports));

        if ($others->contains($port)) {
            return true;
        }

        foreach ($addon->ports ?? [] as $other => $value) {
            if ($other !== $role && $value === $port) {
                return true;
            }
        }

        return false;
    }
}
