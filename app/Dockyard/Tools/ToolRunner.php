<?php

namespace App\Dockyard\Tools;

use App\Dockyard\Detection\Framework;
use App\Dockyard\Detection\ProjectDetector;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Projects\ProjectLocator;
use App\Dockyard\Projects\ProjectTerminal;
use App\Dockyard\Support\FolderPath;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PinnedImages;
use App\Dockyard\Support\TerminalMode;
use App\Models\Project;

/**
 * Runs a utility tool in a container that is removed when it ends
 * (`docker run --rm`), with the folder mounted at /app and the user's
 * uid, so the files it writes are the user's. Any folder will do, also
 * one that is not registered: a fresh clone needs `composer install`
 * before its first `up`. Inside a registered project it mounts the
 * project's root, picks the PHP or Node series the project asks for and,
 * while the project runs, joins its network, so the tool reaches its
 * services; the shared network, when there is one, reaches the add-ons.
 */
final class ToolRunner
{
    /** Where the folder is mounted in the container. */
    public const MOUNT = '/app';

    /** Where the tool's cache is mounted in the container. */
    public const CACHE = '/cache';

    /**
     * @param  array<int|string, string>  $phpImages  the CLI images by PHP series, the default first (config dockyard.tool_images.php)
     * @param  array<int|string, string>  $nodeImages  the images by Node series, the default first (config dockyard.compose_images.node)
     * @param  array<int|string, string>  $laravelNode  the Node series of each major version of Laravel (config dockyard.laravel_node)
     */
    public function __construct(
        private readonly ProjectLocator $locator,
        private readonly ProjectDetector $detector,
        private readonly Docker $docker,
        private readonly Paths $paths,
        private readonly array $phpImages,
        private readonly array $nodeImages,
        private readonly array $laravelNode,
        private readonly string $network,
    ) {}

    /**
     * Run $tool with $args in the folder $cwd, attached to the terminal,
     * and return its exit code.
     *
     * @param  list<string>  $args
     *
     * @throws DockyardException when the folder does not exist or Docker does not answer
     */
    public function run(Tool $tool, array $args, string $cwd, TerminalMode $terminal): int
    {
        if (! is_dir($cwd)) {
            throw new DockyardException('The folder :path does not exist.', ['path' => $cwd]);
        }

        $cwd = FolderPath::normalize($cwd);
        $project = $this->locator->containing($cwd);
        $root = $project !== null ? FolderPath::normalize($project->path) : $cwd;

        $this->docker->ensureAvailable();

        $cache = $this->paths->toolCache($tool->family());

        if (! is_dir($cache)) {
            mkdir($cache, 0700, true);
        }

        return $this->docker->runAttached([
            'run', '--rm',
            ...$terminal->runFlags(),
            ...($terminal->hasTty() ? ProjectTerminal::terminalEnv() : []),
            ...$this->user(),
            '--volume', "{$root}:".self::MOUNT,
            ...$this->nodeModules($tool, $project),
            '--workdir', self::MOUNT.substr($cwd, strlen($root)),
            '--volume', "{$cache}:".self::CACHE,
            '--env', 'HOME='.self::CACHE,
            '--env', 'COMPOSER_HOME='.self::CACHE.'/composer',
            '--env', 'npm_config_cache='.self::CACHE.'/npm',
            ...$this->networks($project),
            $this->image($tool, $root),
            $tool->binary(),
            ...$args,
        ], $cwd, $terminal);
    }

    /**
     * A compose file Dockyard generated keeps `node_modules` in a named
     * volume (its native binaries are Linux's): Node, npm and npx mount it
     * over the folder's, so what they install is what Vite sees, and no
     * Linux binaries land in the Mac's folder. Only when the volume exists.
     *
     * @return list<string>
     */
    private function nodeModules(Tool $tool, ?Project $project): array
    {
        if ($tool->family() !== 'node' || $project === null || ! $project->hasGeneratedCompose()) {
            return [];
        }

        $volume = $project->composeProjectName().'_node_modules';

        if (! in_array($volume, $this->docker->volumesOf($project->composeProjectName()), true)) {
            return [];
        }

        return ['--volume', "{$volume}:".self::MOUNT.'/node_modules'];
    }

    /**
     * The image for the PHP or Node series the folder asks for, else the
     * default one. A Laravel project without a Node version gets the one its
     * Laravel was released with, as its generated compose file does.
     */
    private function image(Tool $tool, string $root): string
    {
        if ($tool->family() === 'php') {
            return PinnedImages::pick($this->phpImages, $this->detector->phpVersion($root));
        }

        $stack = $this->detector->detect($root);
        $laravel = $stack->knownFramework() === Framework::Laravel ? $stack->version : null;

        return PinnedImages::pick($this->nodeImages, $this->detector->nodeVersion($root) ?? PinnedImages::laravelNode($this->laravelNode, $laravel));
    }

    /**
     * `--user uid:gid` of this user, so what the tool writes in the folder
     * is theirs; nothing when PHP cannot tell (no posix extension).
     *
     * @return list<string>
     */
    private function user(): array
    {
        if (! function_exists('posix_getuid') || ! function_exists('posix_getgid')) {
            return [];
        }

        return ['--user', posix_getuid().':'.posix_getgid()];
    }

    /**
     * The shared network, when it exists, and the default network of the
     * project's Compose project while the project runs.
     *
     * @return list<string>
     */
    private function networks(?Project $project): array
    {
        $networks = [];

        if ($this->docker->networkExists($this->network)) {
            $networks[] = $this->network;
        }

        if ($project !== null && $this->docker->runningServices($project->composeProjectName()) !== []) {
            $default = $project->composeProjectName().'_default';

            if ($this->docker->networkExists($default)) {
                $networks[] = $default;
            }
        }

        return array_merge(...array_map(fn (string $network) => ['--network', $network], $networks));
    }
}
