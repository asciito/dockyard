<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\LocalDomain;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Models\Addon;
use Illuminate\Contracts\Process\ProcessResult;
use Symfony\Component\Yaml\Yaml;

/**
 * The files Dockyard writes for each add-on (its compose and, for web UIs,
 * its router site) and the `docker compose` commands that run on them.
 */
final class AddonCompose
{
    public function __construct(
        private readonly Docker $docker,
        private readonly CaddyConfig $caddy,
        private readonly Router $router,
        private readonly Paths $paths,
        private readonly string $network,
    ) {}

    /**
     * Write the add-on's compose file and, for a web UI, its router site.
     * Caddy only serves the console at <name>.localhost once it reloads the
     * new site.
     */
    public function write(Addon $addon): void
    {
        $this->writeCompose($addon);

        if ($this->writeSite($addon)) {
            $this->router->reloadQuietly();
        }
    }

    /**
     * Rewrite every add-on's compose and site (e.g. after the published
     * ports changed). The caller reloads the router when this returns
     * whether a site changed.
     */
    public function sync(): bool
    {
        $sitesWritten = [];

        foreach (Addon::all() as $addon) {
            $this->writeCompose($addon);
            $sitesWritten[] = $this->writeSite($addon);
        }

        return in_array(true, $sitesWritten, true);
    }

    /**
     * Delete the add-on's compose file and its folder.
     */
    public function forget(Addon $addon): void
    {
        $file = $this->paths->addonCompose($addon->key);

        @unlink($file);
        @rmdir(dirname($file));
    }

    /**
     * `docker compose` with $args for the add-on, with its compose file when
     * it still has one.
     *
     * @param  list<string>  $args
     */
    public function run(Addon $addon, array $args, ?callable $output = null): ProcessResult
    {
        [$file, $cwd] = $this->composeFile($addon);

        return $this->docker->compose($addon->composeProjectName(), $file, $args, $cwd, $output);
    }

    /**
     * Docker::composeDown() for the add-on, with its compose file when it
     * still has one.
     *
     * @param  list<string>  $options  extra options for `docker compose down`
     */
    public function down(Addon $addon, int $timeout, array $options = [], ?callable $output = null): ProcessResult
    {
        [$file, $cwd] = $this->composeFile($addon);

        return $this->docker->composeDown($addon->composeProjectName(), $file, $timeout, $options, $cwd, $output);
    }

    /**
     * The add-on's compose file and the folder compose runs in, or two nulls
     * when the file is gone: compose then finds the add-on by its Compose
     * project alone.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function composeFile(Addon $addon): array
    {
        $file = $this->paths->addonCompose($addon->key);

        return is_file($file) ? [$file, dirname($file)] : [null, null];
    }

    /**
     * The compose file holds credentials, so it is readable by the user only.
     */
    private function writeCompose(Addon $addon): void
    {
        $type = $addon->type;

        $service = array_filter([
            'image' => $addon->image(),
            'restart' => 'no',
            'entrypoint' => $type->entrypoint($addon),
            'command' => $type->command($addon),
            'environment' => $type->environment($addon) ?: null,
            'ports' => $this->publishedPorts($addon),
            'volumes' => ["data:{$type->dataPath()}"],
            'labels' => ['dev.dockyard.addon' => $type->value],
            'networks' => [$this->network => ['aliases' => [$addon->name]]],
        ], fn ($value) => $value !== null);

        $compose = [
            'name' => $addon->composeProjectName(),
            'services' => [$addon->service() => $service],
            'volumes' => ['data' => ['name' => $addon->volume()]],
            'networks' => [$this->network => ['external' => true]],
        ];

        $header = "# Managed by Dockyard. Changes are overwritten: edit the add-on in the app.\n";

        PrivateFile::replace($this->paths->addonCompose($addon->key), $header.Yaml::dump($compose, 6, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE));
    }

    /**
     * Each container port, published on 127.0.0.1 at the add-on's host port
     * for that role.
     *
     * @return list<string>
     */
    private function publishedPorts(Addon $addon): array
    {
        $ports = [];

        foreach ($addon->type->ports() as $role => $container) {
            $ports[] = "127.0.0.1:{$addon->ports[$role]}:{$container}";
        }

        return $ports;
    }

    /**
     * The router site of an add-on with a web UI. Returns whether the file
     * changed: Caddy needs a reload to serve it.
     */
    private function writeSite(Addon $addon): bool
    {
        $role = $addon->type->webPort();

        if ($role === null) {
            return false;
        }

        $upstream = "{$addon->name}:{$addon->type->ports()[$role]}";

        return $this->caddy->writeProxy($addon->site(), $addon->name, LocalDomain::for($addon->name), $upstream);
    }
}
