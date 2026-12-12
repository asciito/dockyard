<?php

namespace App\Dockyard\Router;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Settings;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use Illuminate\Contracts\Process\ProcessResult;

/**
 * The router's Compose project: its names, the compose file and the
 * snapshot Dockerfile Dockyard writes for it, the snapshot image built from
 * them, and `docker compose` run on it. No project or add-on may take its
 * Compose project name (Slug::reservedNames()).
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
     * The label that records, on the snapshot image, the hash of what it was
     * built from (see ensureSnapshotImage()).
     */
    private const INPUTS_LABEL = 'dev.dockyard.inputs';

    /**
     * @param  array<string, string>  $containers  container name by role
     * @param  array{caddy: string, playwright: string}  $images  pinned images (config dockyard.images)
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly Settings $settings,
        private readonly Docker $docker,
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
     * by another version of Dockyard.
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
     * Port mappings of the router, one YAML list item per line. Only on the
     * loopback addresses unless the user exposes the sites to the network:
     * otherwise anyone on the same Wi-Fi reaches the projects in development.
     *
     * @param  array<int, int>  $ports  host port => container port
     */
    private function publishedPorts(array $ports): string
    {
        $addresses = $this->settings->exposeToNetwork() ? [''] : ['127.0.0.1:', '[::1]:'];
        $lines = [];

        foreach ($ports as $host => $container) {
            foreach ($addresses as $address) {
                $lines[] = "      - \"{$address}{$host}:{$container}\"";
            }
        }

        return implode("\n", $lines);
    }

    private function composeFile(): string
    {
        $image = $this->caddyImage();
        $container = $this->caddyContainer();
        $ports = $this->publishedPorts([$this->settings->httpPort() => 80, $this->settings->httpsPort() => 443]);
        $snapshotImage = self::SNAPSHOT_IMAGE;
        $label = self::INPUTS_LABEL;

        return <<<YAML
# Managed by Dockyard. Changes are overwritten.
name: {$this->composeProject}

services:
  caddy:
    image: {$image}
    container_name: {$container}
    restart: "no"
    ports:
{$ports}
    volumes:
      - ./Caddyfile:/etc/caddy/Caddyfile:ro
      - ./sites:/etc/caddy/sites:ro
      - ./errors:/etc/caddy/errors:ro
      - ./certs:/certs:ro
      - caddy_data:/data
      - caddy_config:/config
    labels:
      dev.dockyard.role: router
    networks:
      - {$this->network}

  snapshot:
    build:
      context: .
      dockerfile: snapshot.Dockerfile
      labels:
        {$label}: {$this->snapshotInputsHash()}
    image: {$snapshotImage}
    profiles: ["tools"]
    init: true
    user: pwuser
    read_only: true
    cap_drop: [ALL]
    security_opt: ["no-new-privileges:true"]
    # Chromium keeps its profile in /tmp. Ports below 1024 (the router's 80
    # and 443, forwarded inside the container) need no privileges.
    tmpfs: [/tmp]
    environment:
      HOME: /tmp
    sysctls:
      net.ipv4.ip_unprivileged_port_start: 0
    networks:
      - {$this->network}

networks:
  {$this->network}:
    external: true

volumes:
  caddy_data:
  caddy_config:

YAML;
    }

    /**
     * playwright-core installed from the lockfile, with the integrity hashes
     * npm checks, and without running any package's install scripts. The
     * script is copied, not mounted: Dockyard's files are 0600, and pwuser
     * could not read a mounted one owned by the user wherever the Docker
     * engine shares folders with their owner and mode (Colima's virtiofs). The copies are
     * made readable for the same reason.
     */
    private function snapshotDockerfile(): string
    {
        return <<<DOCKER
FROM {$this->images['playwright']}
WORKDIR /opt/snapshot
COPY --chmod=0644 snapshot/package.json snapshot/package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY --chmod=0644 snapshot/snapshot.mjs ./

DOCKER;
    }
}
