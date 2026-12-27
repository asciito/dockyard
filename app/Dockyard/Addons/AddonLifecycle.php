<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\ContainerStatus;
use App\Dockyard\Support\ProgressWriter;
use App\Dockyard\Support\Slug;
use App\Models\Addon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Creates, edits, starts, stops and removes add-ons. Each one is its own
 * Compose project, so starting or stopping one never touches the others.
 */
final class AddonLifecycle
{
    public function __construct(
        private readonly AddonRules $rules,
        private readonly AddonAllocator $allocator,
        private readonly AddonCompose $compose,
        private readonly Docker $docker,
        private readonly CaddyConfig $caddy,
        private readonly Router $router,
        private readonly Operations $operations,
        private readonly string $network,
    ) {}

    /**
     * Refuse the name, version and main port create() would use, without
     * asking Docker, and return the name the add-on would get: $name as a
     * slug, or the type's first free one.
     *
     * @throws DockyardException when the name is taken or reserved, the version is not an image tag, or the port is taken
     */
    public function assertCanCreate(AddonType $type, ?string $name = null, ?string $version = null, ?int $port = null): string
    {
        $hasName = $name !== null && trim($name) !== '';
        $name = Slug::make($hasName ? $name : $this->allocator->suggestName($type));
        $this->rules->assertNameAvailable($name);
        $this->rules->assertValidImageTag(trim($version ?? $type->versions()[0]));

        if ($port !== null) {
            $this->rules->assertPortAvailable($port, null, 'main');
        }

        return $name;
    }

    /**
     * Register a new add-on and write its compose file; it does not start.
     * Without a name it gets the type's (`mysql`, else `mysql-1`…), and
     * without a version the type's default.
     *
     * @param  array<string, int>  $ports  host port by role; missing roles get a free one
     * @param  array<string, string>  $credentials  missing fields get defaults (random passwords)
     */
    public function create(AddonType $type, ?string $name = null, ?string $version = null, array $ports = [], array $credentials = []): Addon
    {
        $name = $this->assertCanCreate($type, $name, $version);

        $knownCredentials = array_intersect_key($credentials, $type->credentialFields());
        $givenCredentials = array_filter($knownCredentials, fn ($value) => $value !== '');

        $key = $this->allocator->freeKey($name);
        $version = trim($version ?? $type->versions()[0]);

        $addon = new Addon([
            'key' => $key,
            'name' => $name,
            'type' => $type,
            'version' => $version,
            'ports' => [],
            'credentials' => [...$type->defaultCredentials(fn () => $this->secret()), ...$givenCredentials],
        ]);

        foreach ($type->ports() as $role => $container) {
            if (isset($ports[$role])) {
                $port = (int) $ports[$role];
                $this->rules->assertPortAvailable($port, $addon, $role);
            } else {
                $port = $this->allocator->suggestPort($container, $addon, $role);
            }

            $addon->ports = [...$addon->ports, $role => $port];
        }

        $this->rules->assertValidCredentials($addon);
        $this->persist($addon);
        $this->compose->write($addon);

        return $addon;
    }

    /**
     * Change the name, version, ports or credentials. The compose file is
     * rewritten; a running add-on picks the changes up when it restarts.
     *
     * @param  array{name?: string, version?: string, ports?: array<string, int>, credentials?: array<string, string>}  $attributes
     */
    public function update(string $key, array $attributes): Addon
    {
        $addon = Addon::findByKeyOrFail($key);

        if (isset($attributes['name']) && $attributes['name'] !== $addon->name) {
            $name = Slug::make($attributes['name']);
            $this->rules->assertNameAvailable($name, $addon);
            $addon->name = $name;
        }

        if (isset($attributes['version'])) {
            $version = trim($attributes['version']);
            $this->rules->assertValidImageTag($version);
            $addon->version = $version;
        }

        foreach ((array) ($attributes['ports'] ?? []) as $role => $port) {
            if (isset($addon->type->ports()[$role])) {
                $port = (int) $port;
                $this->rules->assertPortAvailable($port, $addon, $role);
                $addon->ports = [...$addon->ports, $role => $port];
            }
        }

        foreach (array_intersect_key((array) ($attributes['credentials'] ?? []), $addon->type->credentialFields()) as $field => $value) {
            $addon->credentials = [...$addon->credentials, $field => trim((string) $value)];
        }

        $this->rules->assertValidCredentials($addon);
        $this->persist($addon);
        $this->compose->write($addon);

        return $addon;
    }

    /**
     * Write the add-on's compose file again and start it on the shared
     * network, creating the network when it is missing.
     *
     * @throws DockyardException
     */
    public function start(string $key, ?callable $output = null): Addon
    {
        $addon = Addon::findByKeyOrFail($key);
        $this->compose->write($addon);
        $this->docker->ensureNetwork($this->network);

        ProgressWriter::to($output)->line("docker compose up -d ({$addon->image()})");
        $result = $this->compose->run($addon, ['up', '-d', '--remove-orphans'], $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed(':name could not be started', $result, ['name' => $addon->name]);
        }

        return $addon;
    }

    /**
     * Stop the add-on's container and remove it. Its data volume stays.
     *
     * @throws DockyardException
     */
    public function stop(string $key, ?callable $output = null): Addon
    {
        $addon = Addon::findByKeyOrFail($key);
        $result = $this->compose->down($addon, 10, output: $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed(':name could not be stopped', $result, ['name' => $addon->name]);
        }

        return $addon;
    }

    /**
     * stop() and then start(), so edited settings take effect.
     *
     * @throws DockyardException
     */
    public function restart(string $key, ?callable $output = null): Addon
    {
        // Before it stops: with a stub that cannot be used it would not start again.
        $this->compose->assertCanWrite(Addon::findByKeyOrFail($key));
        $this->stop($key, $output);

        return $this->start($key, $output);
    }

    /**
     * Delete the data volume and start again from an empty one: the
     * credentials in Dockyard are applied to the new database, and the
     * databases Dockyard created in it are forgotten with their data.
     */
    public function reset(string $key, ?callable $output = null): Addon
    {
        $addon = Addon::findByKeyOrFail($key);
        $this->compose->assertCanWrite($addon);
        ProgressWriter::to($output)->line("Removing the data volume {$addon->volume()}…");
        $result = $this->compose->down($addon, 10, ['--volumes'], $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed('The data of :name could not be removed', $result, ['name' => $addon->name]);
        }

        // Before it starts: the data is gone even if it then does not.
        $addon->databases()->delete();

        return $this->start($key, $output);
    }

    /**
     * Stop the add-on and forget it, with its compose file and the logs and
     * results of its operations. Its data volume is kept.
     */
    public function remove(string $key, ?callable $output = null): void
    {
        $this->bringDownAndForget($key, [], $output);
    }

    /**
     * Like remove(), and the data volume is deleted too.
     */
    public function purge(string $key, ?callable $output = null): void
    {
        $this->bringDownAndForget($key, ['--volumes'], $output);
    }

    public function status(Addon $addon): ContainerStatus
    {
        return $this->docker->statusOf($addon->composeProjectName());
    }

    /**
     * The last $lines lines of the add-on's log, with timestamps.
     */
    public function logs(Addon $addon, int $lines = 300): string
    {
        $result = $this->docker->compose($addon->composeProjectName(), null, ['logs', '--tail', (string) $lines, '--no-color', '--timestamps'], timeout: 30);

        return trim($result->output()."\n".$result->errorOutput());
    }

    private function secret(): string
    {
        return Str::password(24, symbols: false);
    }

    /**
     * Save the add-on, once its compose file can be written: a stub that
     * cannot be used would leave it registered without one.
     *
     * The database refuses a key or a name that another process took since
     * the rules checked them.
     */
    private function persist(Addon $addon): void
    {
        $this->compose->assertCanWrite($addon);

        try {
            $addon->save();
        } catch (UniqueConstraintViolationException) {
            throw new DockyardException('Another Dockyard process took the name [:name] at the same time. Try again.', ['name' => $addon->name]);
        }
    }

    /**
     * @param  list<string>  $downOptions  extra options for `docker compose down`
     */
    private function bringDownAndForget(string $key, array $downOptions, ?callable $output): void
    {
        $addon = Addon::findByKeyOrFail($key);

        if ($this->docker->available()) {
            $result = $this->compose->down($addon, 5, $downOptions, $output);

            if ($result->failed()) {
                throw DockyardException::commandFailed(':name could not be removed', $result, ['name' => $addon->name]);
            }
        }

        $this->caddy->remove($addon->site());
        $addon->delete();
        $this->compose->forget($addon);
        $this->operations->forget(OperationKey::addon($addon->key));

        if ($addon->type->webPort() !== null) {
            $this->router->reloadQuietly();
        }
    }
}
