<?php

namespace App\Dockyard\Tools;

use App\Dockyard\Detection\Framework;
use App\Dockyard\Detection\ProjectDetector;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Projects\ProjectLocator;
use App\Dockyard\Projects\ProjectTerminal;
use App\Dockyard\Support\FolderPath;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PinnedImages;
use App\Dockyard\Support\TerminalMode;
use App\Dockyard\Support\Warnings;
use App\Models\Project;
use Closure;

/**
 * Runs a utility tool in a container that is removed when it ends
 * (`docker run --rm`), with the folder mounted at /app and the user's
 * uid, so the files it writes are the user's. Any folder will do, also
 * one that is not registered: a fresh clone needs `composer install`
 * before its first `up`. Inside a registered project it mounts the
 * project's root, picks the PHP or Node series the project asks for and,
 * while the project runs, joins its network, so the tool reaches its
 * services; the shared network, when there is one, reaches the add-ons.
 *
 * Inside a registered project, a tool the project defines itself (see
 * ProjectTools) wins over the catalog's of the same name: a team can pin
 * its own Composer in its repository.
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
        private readonly ProjectTools $projectTools,
        private readonly array $phpImages,
        private readonly array $nodeImages,
        private readonly array $laravelNode,
        private readonly string $network,
    ) {}

    /**
     * Run the tool $name with $args in the folder $cwd, attached to the
     * terminal, and return its exit code: the project's tool of that name
     * when the folder is in a project that defines one, else the catalog's.
     * An image that is not here yet is pulled or built first, as a step of
     * its own: $preparing receives what happens ("Building the image of
     * pint") and the work, which writes its progress to the output it is
     * given, as `up` shows it. Just before the tool starts, $starting
     * receives what runs in the container and where: the image, or the
     * service and its project.
     *
     * @param  list<string>  $args
     * @param  (Closure(string $command, string $where): void)|null  $starting
     * @param  (Closure(string $status, Closure(callable(string): void): void $work): void)|null  $preparing
     *
     * @throws DockyardException when the folder does not exist, there is no such tool, Docker does not answer or the image cannot be pulled or built
     */
    public function run(string $name, array $args, string $cwd, TerminalMode $terminal, ?Closure $starting = null, ?Closure $preparing = null): int
    {
        $preparing ??= fn (string $status, Closure $work) => $work(fn (string $chunk) => null);

        $cwd = $this->folder($cwd);
        $project = $this->locator->containing($cwd);
        $projectTools = $this->projectToolsOf($project);

        if ($project !== null && isset($projectTools[$name])) {
            $this->docker->ensureAvailable();
            $step = $this->projectTools->pendingImage($projectTools[$name]);

            if ($step !== null) {
                $preparing(
                    $step === 'build' ? "Building the image of {$name}" : "Pulling the image of {$name}",
                    fn (callable $output) => $this->projectTools->prepareImage($project, $name, $step, $output),
                );
            }

            $command = $this->projectTools->commandLine($projectTools[$name], $args);
            $starting?->__invoke($command !== [] ? implode(' ', $command) : $name, "{$name}, {$project->name}");

            return $this->projectTools->run($project, $name, $projectTools[$name], $args, $this->uid(), $terminal);
        }

        $tool = Tool::tryFrom($name) ?? throw new DockyardException('There is no [:tool] tool. Available: :tools.', [
            'tool' => $name,
            'tools' => implode(', ', [...array_column(Tool::cases(), 'value'), ...array_keys($projectTools)]),
        ]);

        return $this->runCatalog($tool, $args, $cwd, $project, $terminal, $starting, $preparing);
    }

    /**
     * The tools that can run in the folder $cwd: the catalog's and those of
     * the project it is in.
     *
     * @return array{catalog: list<string>, project: list<string>}
     *
     * @throws DockyardException when the folder does not exist
     */
    public function available(string $cwd): array
    {
        $projectTools = $this->projectToolsOf($this->locator->containing($this->folder($cwd)));

        return ['catalog' => array_column(Tool::cases(), 'value'), 'project' => array_keys($projectTools)];
    }

    /**
     * $cwd, normalized.
     *
     * @throws DockyardException when it does not exist
     */
    private function folder(string $cwd): string
    {
        if (! is_dir($cwd)) {
            throw new DockyardException('The folder :path does not exist.', ['path' => $cwd]);
        }

        return FolderPath::normalize($cwd);
    }

    /**
     * The tools of $project, none outside a project. When Compose cannot
     * read its files, a warning says so and the catalog is still there.
     *
     * @return array<string, array{user: ?string, image: string, builds: bool, entrypoint: list<string>, command: list<string>}>
     */
    private function projectToolsOf(?Project $project): array
    {
        if ($project === null) {
            return [];
        }

        try {
            return $this->projectTools->of($project);
        } catch (DockyardException $e) {
            app(Warnings::class)->add(new Message('Could not read the tools of :name, so only the catalog is offered: :reason', ['name' => $project->name, 'reason' => $e->getMessage()]));

            return [];
        }
    }

    /**
     * Run a tool of the catalog.
     *
     * @param  list<string>  $args
     */
    private function runCatalog(Tool $tool, array $args, string $cwd, ?Project $project, TerminalMode $terminal, ?Closure $starting, Closure $preparing): int
    {
        $root = $project !== null ? FolderPath::normalize($project->path) : $cwd;

        $this->docker->ensureAvailable();

        $cache = $this->paths->toolCache($tool->family());

        if (! is_dir($cache)) {
            mkdir($cache, 0700, true);
        }

        $image = $this->image($tool, $root);

        if (! $this->docker->imageExists($image)) {
            $preparing("Pulling {$image}", fn (callable $output) => $this->docker->pull($image, $output));
        }

        $starting?->__invoke(implode(' ', [$tool->binary(), ...$args]), $image);

        return $this->docker->runAttached([
            'run', '--rm',
            ...$terminal->runFlags(),
            ...($terminal->hasTty() ? ProjectTerminal::terminalEnv() : []),
            ...($this->uid() !== null ? ['--user', $this->uid()] : []),
            '--volume', "{$root}:".self::MOUNT,
            ...$this->nodeModules($tool, $project),
            '--workdir', self::MOUNT.substr($cwd, strlen($root)),
            '--volume', "{$cache}:".self::CACHE,
            '--env', 'HOME='.self::CACHE,
            '--env', 'COMPOSER_HOME='.self::CACHE.'/composer',
            '--env', 'npm_config_cache='.self::CACHE.'/npm',
            ...$this->networks($project),
            $image,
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
     * This user's `uid:gid`, so what a tool writes in the folder is theirs;
     * null when PHP cannot tell (no posix extension).
     */
    private function uid(): ?string
    {
        if (! function_exists('posix_getuid') || ! function_exists('posix_getgid')) {
            return null;
        }

        return posix_getuid().':'.posix_getgid();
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
