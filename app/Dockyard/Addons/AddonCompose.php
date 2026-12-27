<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\LocalDomain;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Dockyard\Support\Stubs;
use App\Dockyard\Support\Warnings;
use App\Models\Addon;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Arr;
use SensitiveParameter;
use Symfony\Component\Yaml\Yaml;

/**
 * The files Dockyard writes for each add-on (its compose, from the stub of
 * its type in stubs/addons, and, for web UIs, its router site) and the
 * `docker compose` commands that run on them.
 */
final class AddonCompose
{
    public function __construct(
        private readonly Docker $docker,
        private readonly CaddyConfig $caddy,
        private readonly Router $router,
        private readonly Paths $paths,
        private readonly Stubs $stubs,
        private readonly string $network,
    ) {}

    /**
     * Write the add-on's compose file and, for a web UI, its router site.
     * Caddy only serves the console at <name>.localhost once it reloads the
     * new site.
     *
     * @throws DockyardException when its stub cannot be used: nothing is written then
     */
    public function write(Addon $addon): void
    {
        $this->writeCompose($addon);

        if ($this->writeSite($addon)) {
            $this->router->reloadQuietly();
        }
    }

    /**
     * Refuse the add-on when its stub cannot be used, before a change that
     * would end by writing its compose file.
     *
     * @throws DockyardException
     */
    public function assertCanWrite(Addon $addon): void
    {
        $this->render($addon);
    }

    /**
     * Rewrite every add-on's compose and site (e.g. after the published
     * ports changed). The caller reloads the router when this returns
     * whether a site changed. An add-on whose stub cannot be used keeps the
     * compose file it has, with a warning: the others are still written.
     */
    public function sync(): bool
    {
        $sitesWritten = [];

        foreach (Addon::all() as $addon) {
            try {
                $this->writeCompose($addon);
            } catch (DockyardException $e) {
                report($e);
                app(Warnings::class)->add($e->reason);
            }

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
     * Run $command in the add-on's running container, without a terminal,
     * with $input as its input. The service has the name of its type.
     *
     * @param  non-empty-list<string>  $command
     *
     * @throws DockyardException when it runs past $timeout seconds
     */
    public function exec(Addon $addon, array $command, #[SensitiveParameter] string $input, int $timeout): ProcessResult
    {
        [$file, $cwd] = $this->composeFile($addon);

        return $this->docker->compose($addon->composeProjectName(), $file, ['exec', '-T', $addon->type->value, ...$command], $cwd, timeout: $timeout, input: $input);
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
        PrivateFile::replace($this->paths->addonCompose($addon->key), $this->render($addon));
    }

    /**
     * The compose file of the add-on. Its stub may leave out the image, to
     * run another one; without any other value the add-on would not be what
     * the app says it is.
     *
     * @throws DockyardException when its stub cannot be used
     */
    private function render(Addon $addon): string
    {
        $values = $this->values($addon);
        $compose = $this->stubs->renderCompose("addons/{$addon->type->value}.stub", $values, required: array_keys(Arr::except($values, 'image')));

        return "# Managed by Dockyard. Changes are overwritten: edit the add-on in the app.\n".$compose;
    }

    /**
     * What the stub's placeholders stand for. Each value is a whole YAML
     * scalar, with quotes when it needs them, except the ports, which are
     * numbers, and the bucket (see bucketArgument()).
     *
     * @return array<string, string>
     */
    private function values(Addon $addon): array
    {
        $texts = [
            'compose_project' => $addon->composeProjectName(),
            'image' => $addon->image(),
            'name' => $addon->name,
            'volume' => $addon->volume(),
            'network' => $this->network,
            ...array_intersect_key($addon->credentials, $addon->type->credentialFields()),
        ];

        $values = array_map(fn (string $text) => Yaml::dump($text), $texts);

        foreach (array_keys($addon->type->ports()) as $role) {
            $values["{$role}_port"] = (string) (int) $addon->ports[$role];
        }

        if (isset($addon->type->credentialFields()['bucket'])) {
            $values['bucket'] = self::bucketArgument($addon->credentials['bucket'] ?: 'dockyard');
        }

        return $values;
    }

    /**
     * RustFS reads a folder in /data as a bucket, so a shell command in its
     * stub creates it: the bucket is quoted as an argument of that command
     * and escaped for the double-quoted YAML scalar the command is in.
     */
    private static function bucketArgument(string $bucket): string
    {
        return substr(json_encode(escapeshellarg($bucket), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 1, -1);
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
