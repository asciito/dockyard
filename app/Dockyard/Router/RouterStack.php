<?php

namespace App\Dockyard\Router;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Settings;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Stubs;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * The router's Compose project: its names, the compose file and the
 * snapshot Dockerfile Dockyard writes for it from stubs/router, the snapshot
 * image built from them, and `docker compose` run on it. No project or add-on
 * may take its Compose project name (Slug::reservedNames()).
 */
class RouterStack
{
    /**
     * The image of the snapshot tool, built from the Dockerfile written here.
     */
    private const SNAPSHOT_IMAGE = 'dockyard/snapshot:local';

    /**
     * The files the snapshot image copies from resources/router/snapshot.
     */
    private const SNAPSHOT_FILES = ['package.json', 'package-lock.json', 'snapshot.mjs'];

    /**
     * Playwright's own image, 3.65 GB with three browsers, in the version of
     * the lockfile: only a Dockerfile stub the user edited while Dockyard
     * built on it asks for it.
     */
    private const PLAYWRIGHT_IMAGE = 'mcr.microsoft.com/playwright:v%s-noble';

    /**
     * The label that records, on the snapshot image, the hash of what it was
     * built from (see ensureSnapshotImage()).
     */
    private const INPUTS_LABEL = 'dev.dockyard.inputs';

    /**
     * @param  array<string, string>  $containers  container name by role
     * @param  array{caddy: string, node: string}  $images  pinned images (config dockyard.images)
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly Settings $settings,
        private readonly Docker $docker,
        private readonly Stubs $stubs,
        private readonly string $network,
        private readonly string $composeProject,
        private readonly array $containers,
        private readonly array $images,
    ) {}

    public function composeProjectName(): string
    {
        return $this->composeProject;
    }

    /**
     * The shared network the router and every project join.
     */
    public function network(): string
    {
        return $this->network;
    }

    /**
     * The name of the router's Caddy container.
     */
    public function caddyContainer(): string
    {
        return $this->containers['caddy'];
    }

    /**
     * The pinned Caddy image.
     */
    public function caddyImage(): string
    {
        return $this->images['caddy'];
    }

    /**
     * The roles of the router's containers, which are also their Compose
     * services.
     *
     * @return list<string>
     */
    public function containerRoles(): array
    {
        return array_keys($this->containers);
    }

    /**
     * The stack's generated files: the compose file, the snapshot Dockerfile
     * and the files that Dockerfile copies.
     *
     * @return array<string, string> path => contents
     */
    public function files(): array
    {
        $files = [
            $this->paths->routerCompose() => $this->composeFile(),
            $this->paths->snapshotDockerfile() => $this->snapshotDockerfile(),
        ];

        foreach (self::SNAPSHOT_FILES as $name) {
            $files[$this->paths->routerSnapshot($name)] = $this->snapshotFile($name);
        }

        return $files;
    }

    /**
     * Run `docker compose` on the router's stack.
     *
     * @param  list<string>  $args
     */
    public function compose(array $args, ?callable $output = null, int $timeout = 1800): ProcessResult
    {
        return $this->docker->compose($this->composeProject, $this->paths->routerCompose(), $args, $this->paths->router(), $output, $timeout);
    }

    /**
     * Build the snapshot image only when it is missing or was built from
     * other files: building again, even with everything cached, asks the
     * registry for the base image every time. The image carries the hash of
     * its Dockerfile and of the files it copies, so the check is one local
     * `docker image inspect`, and it also catches an image deleted or built
     * by another version of Dockyard. The image it replaces is deleted.
     *
     * Compose is not left to build a missing image on `run`: by default it
     * would first try to pull it, by its name, from Docker Hub.
     *
     * @throws DockyardException when the build fails, prefixed by $what
     */
    public function ensureSnapshotImage(Message $what, ?callable $output = null): void
    {
        $format = '{{ index .Config.Labels "'.self::INPUTS_LABEL.'" }}';
        $inspect = $this->docker->run(['image', 'inspect', '--format', $format, self::SNAPSHOT_IMAGE], timeout: 30);

        if ($inspect->successful() && trim($inspect->output()) === $this->snapshotInputsHash()) {
            return;
        }

        // Built apart from the run so its progress reaches the log.
        $build = $this->compose(['--profile', 'tools', 'build', 'snapshot'], $output, timeout: 900);

        if ($build->failed()) {
            throw DockyardException::commandFailed($what, $build);
        }

        $this->removeSupersededImages();
    }

    /**
     * Delete the snapshot images a build left without a name: Docker keeps
     * them on disk for good. Only dangling images with the label the router's
     * compose file puts on them, so never one of the user's, and Docker skips
     * those a container still uses. The new image is ready by then, so
     * failing here only leaves the old one for the next build.
     */
    private function removeSupersededImages(): void
    {
        $result = rescue(fn () => $this->docker->run(['image', 'prune', '--force', '--filter', 'label='.self::INPUTS_LABEL], timeout: 60));

        if ($result?->failed()) {
            Log::warning('The superseded thumbnail images could not be removed.', ['error' => trim($result->errorOutput())]);
        }
    }

    /**
     * The hash of what the snapshot image is built from: its Dockerfile and
     * the files that Dockerfile copies.
     */
    private function snapshotInputsHash(): string
    {
        $inputs = [$this->snapshotDockerfile(), ...array_map($this->snapshotFile(...), self::SNAPSHOT_FILES)];

        return hash('sha256', implode("\0", $inputs));
    }

    private function snapshotFile(string $name): string
    {
        return (string) file_get_contents(resource_path("router/snapshot/{$name}"));
    }

    /**
     * Port mappings of the router, one YAML list item per line, indented as
     * the `{{ ports }}` of the stub is. Only on the loopback addresses unless
     * the user exposes the sites to the network: otherwise anyone on the same
     * Wi-Fi reaches the projects in development.
     *
     * @param  array<int, int>  $ports  host port => container port
     */
    private function publishedPorts(array $ports): string
    {
        $addresses = $this->settings->exposeToNetwork() ? [''] : ['127.0.0.1:', '[::1]:'];
        $lines = [];

        foreach ($ports as $host => $container) {
            foreach ($addresses as $address) {
                $lines[] = "- \"{$address}{$host}:{$container}\"";
            }
        }

        return implode("\n      ", $lines);
    }

    /**
     * The stub may leave out the image, to run another one. Everything else
     * in it is what the rest of Dockyard counts on.
     */
    private function composeFile(): string
    {
        $values = [
            'compose_project' => $this->composeProject,
            'caddy_image' => $this->caddyImage(),
            'caddy_container' => $this->caddyContainer(),
            'ports' => $this->publishedPorts([$this->settings->httpPort() => 80, $this->settings->httpsPort() => 443]),
            'network' => $this->network,
            'snapshot_label' => self::INPUTS_LABEL,
            'snapshot_inputs' => $this->snapshotInputsHash(),
            'snapshot_image' => self::SNAPSHOT_IMAGE,
        ];

        return "# Managed by Dockyard. Changes are overwritten.\n"
            .$this->stubs->renderCompose('router/compose.stub', $values, required: array_keys(Arr::except($values, 'caddy_image')));
    }

    /**
     * Node with playwright-core from the lockfile, whose integrity hashes npm
     * checks, without running any package's install scripts. playwright-core
     * then installs the browser of its own version, so the lockfile is the
     * only place that pins Playwright. The script is copied, not mounted:
     * Dockyard's files are 0600, and pwuser could not read a mounted one
     * owned by the user wherever the Docker engine shares folders with their
     * owner and mode (Colima's virtiofs). The copies are made readable for
     * the same reason.
     */
    private function snapshotDockerfile(): string
    {
        return $this->stubs->render('router/snapshot.Dockerfile.stub', [
            'node_image' => $this->images['node'],
            'playwright_image' => sprintf(self::PLAYWRIGHT_IMAGE, $this->playwrightVersion()),
        ]);
    }

    /**
     * The version of playwright-core in the lockfile.
     */
    private function playwrightVersion(): string
    {
        $lock = json_decode($this->snapshotFile('package-lock.json'), true, flags: JSON_THROW_ON_ERROR);

        return $lock['packages']['node_modules/playwright-core']['version'];
    }
}
