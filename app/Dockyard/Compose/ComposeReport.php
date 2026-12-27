<?php

namespace App\Dockyard\Compose;

use App\Dockyard\Support\FolderPath;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Message;
use LogicException;

/**
 * What ComposeInspector learned from a compose file: whether Dockyard can
 * route it, its services, the upstream it suggests and the extra subdomains
 * its labels ask for. It is a snapshot: reading the file again gives a new one.
 *
 * A service summary keeps what routing needs: the image (or `build`), the
 * container ports, the host ports, container ports and host address of each
 * `ports:` entry (in the order the file lists them, see PortMapping), its
 * networks, its `network_mode` (with one, it cannot join the shared
 * network) and its `dockyard.*` labels.
 *
 * $resolved says Compose itself resolved the model (ComposeResolver):
 * overrides, includes, profiles and variables as `docker compose up` sees
 * them. Otherwise Dockyard parsed the file on its own, and $approximation
 * says why Compose could not, when it was asked.
 *
 * @phpstan-type Mapping array{published: list<int>, targets: list<int>, host_ip: ?string}
 * @phpstan-type ServiceSummary array{image: ?string, ports: list<int>, mappings: list<Mapping>, networks: list<string>, label_port: ?int, label_service: bool, label_host: ?string, label_vite: bool, network_mode: ?string}
 * @phpstan-type Route array{service: string, port: int}
 */
final class ComposeReport
{
    /**
     * @param  string|null  $file  the compose file read, or null when the folder has none
     * @param  list<Message>  $errors  blocking problems
     * @param  list<Message>  $warnings  non-blocking problems
     * @param  array<string, ServiceSummary>  $services  keyed by service name
     * @param  array<string, Route>  $routes  extra subdomains, keyed by host label
     * @param  string|null  $networkKey  key under top-level `networks` that already names the shared network
     * @param  array<string, mixed>  $raw  the parsed compose file, or the model Compose resolved
     * @param  array<string, Route>|null  $labelRoutes  the subdomains of the labels; $routes when not given
     * @param  list<string>|null  $viteServices  the Vite servers; the `dockyard.vite` services when not given
     * @param  list<Message>|null  $composeWarnings  the warnings of the compose file; $warnings when not given
     * @param  array<string, array<int, int|null>>  $publishedPorts  host ports the user moved (to another port) or stopped publishing (null), by service
     * @param  bool  $configured  whether the project's saved settings were applied (withConfiguration())
     */
    public function __construct(
        public readonly ?string $file,
        public readonly array $errors,
        public readonly array $warnings,
        public readonly array $services,
        public readonly ?string $suggestedService,
        public readonly ?int $suggestedPort,
        public readonly array $routes = [],
        public readonly ?string $networkKey = null,
        public readonly array $raw = [],
        public readonly bool $resolved = false,
        public readonly ?Message $approximation = null,
        ?array $labelRoutes = null,
        ?array $viteServices = null,
        ?array $composeWarnings = null,
        public readonly array $publishedPorts = [],
        public readonly bool $configured = false,
    ) {
        $this->labelRoutes = $labelRoutes ?? $routes;
        $this->viteServices = $viteServices ?? self::reachableVite($services, fn (string $name, array $service): bool => $service['label_vite']);
        $this->composeWarnings = $composeWarnings ?? $warnings;
    }

    /**
     * The extra subdomains the `dockyard.host` labels ask for, before the
     * user's choices (withConfiguration()) replace some of them.
     *
     * @var array<string, Route>
     */
    public readonly array $labelRoutes;

    /**
     * The services that run a Vite dev server: the `dockyard.vite` ones,
     * or the ones the user marked (withConfiguration()).
     *
     * @var list<string>
     */
    public readonly array $viteServices;

    /**
     * The warnings of the compose file itself, without the ones about the
     * user's choices.
     *
     * @var list<Message>
     */
    public readonly array $composeWarnings;

    /**
     * This report with the routing the project's saved settings give
     * (ProjectServices::configure()): its extra subdomains, its Vite
     * servers and the warnings about them. It replaces any earlier
     * configuration, so it can be applied again.
     *
     * @param  array<string, Route>  $routes
     * @param  list<string>  $viteServices
     * @param  list<Message>  $warnings
     * @param  array<string, array<int, int|null>>  $publishedPorts
     */
    public function withConfiguration(array $routes, array $viteServices, array $warnings, array $publishedPorts = []): self
    {
        return new self(
            file: $this->file,
            errors: $this->errors,
            warnings: [...$this->composeWarnings, ...$warnings],
            services: $this->services,
            suggestedService: $this->suggestedService,
            suggestedPort: $this->suggestedPort,
            routes: $routes,
            networkKey: $this->networkKey,
            raw: $this->raw,
            resolved: $this->resolved,
            approximation: $this->approximation,
            labelRoutes: $this->labelRoutes,
            viteServices: $viteServices,
            composeWarnings: $this->composeWarnings,
            publishedPorts: $publishedPorts,
            configured: true,
        );
    }

    /**
     * Refuse a report the project's saved settings were not applied to
     * (ProjectServices::configure()): it would miss the user's choices.
     *
     * @throws LogicException
     */
    public function assertConfigured(): void
    {
        if (! $this->configured) {
            throw new LogicException('The compose report must come from ProjectServices::configure().');
        }
    }

    /**
     * Each host port the project publishes once Dockyard's override is
     * applied: `port` is the one the compose file publishes, `published`
     * the one the host gets after the user's choice (publishedPorts).
     * Ports of the router ($reservedPorts), which the override frees, and
     * ports the user stopped publishing are left out.
     *
     * @param  list<int>  $reservedPorts
     * @return list<array{service: string, port: int, published: int}>
     */
    public function hostPorts(array $reservedPorts): array
    {
        $ports = [];

        foreach ($this->services as $service => $summary) {
            $chosen = $this->publishedPorts[$service] ?? [];

            foreach ($summary['mappings'] as $mapping) {
                if (self::publishesReserved($mapping, $reservedPorts)) {
                    continue;
                }

                foreach ($mapping['published'] as $port) {
                    $published = array_key_exists($port, $chosen) ? $chosen[$port] : $port;

                    if ($published !== null) {
                        $ports[] = ['service' => (string) $service, 'port' => $port, 'published' => $published];
                    }
                }
            }
        }

        return $ports;
    }

    /**
     * The services $isVite marks as Vite servers that can join the shared
     * network: one with `network_mode` cannot.
     *
     * @param  array<string, ServiceSummary>  $services
     * @param  callable(string, ServiceSummary): bool  $isVite
     * @return list<string>
     */
    public static function reachableVite(array $services, callable $isVite): array
    {
        $vite = [];

        foreach ($services as $name => $service) {
            if ($service['network_mode'] === null && $isVite((string) $name, $service)) {
                $vite[] = (string) $name;
            }
        }

        return $vite;
    }

    /**
     * Whether a `ports:` entry publishes a host port of the router
     * ($reservedPorts), which Dockyard's override frees.
     *
     * @param  Mapping  $mapping
     * @param  list<int>  $reservedPorts
     */
    public static function publishesReserved(array $mapping, array $reservedPorts): bool
    {
        return array_intersect($mapping['published'], $reservedPorts) !== [];
    }

    /**
     * The port Dockyard routes to on $service when nothing chose one (see
     * portOf()), or null when the file has no such service.
     */
    public function declaredPort(string $service): ?int
    {
        $summary = $this->services[$service] ?? null;

        return $summary === null ? null : self::portOf($summary);
    }

    /**
     * The port Caddy proxies to on a service: its `dockyard.port` label,
     * else a common web port it listens on, else its first port.
     *
     * @param  ServiceSummary  $service
     */
    public static function portOf(array $service): ?int
    {
        if ($service['label_port'] !== null) {
            return $service['label_port'];
        }

        foreach ([80, 8080, 8000, 3000] as $common) {
            if (in_array($common, $service['ports'], true)) {
                return $common;
            }
        }

        return $service['ports'][0] ?? null;
    }

    /**
     * Why Dockyard cannot reach $service: with `network_mode`, Compose
     * refuses to add it to any network, the shared one included.
     */
    public static function isolated(string $service, string $networkMode): Message
    {
        return new Message('`:service` uses `network_mode: :mode`, so it cannot join the shared network and Dockyard cannot route to it. Route to the service whose network it uses, or remove `network_mode`.', ['service' => $service, 'mode' => $networkMode]);
    }

    /**
     * Whether Dockyard can route the project: a file was read and nothing
     * blocks it. Warnings do not count.
     */
    public function isValid(): bool
    {
        return $this->exists() && $this->errors === [];
    }

    public function exists(): bool
    {
        return $this->file !== null;
    }

    /** @return list<string> */
    public function serviceNames(): array
    {
        return array_map('strval', array_keys($this->services));
    }

    /**
     * Host ports that Vite servers (viteServices) publish on 127.0.0.1 alone,
     * so nothing of theirs answers on [::1].
     *
     * @return list<int>
     */
    public function vitePortsOnlyOnIpv4Loopback(): array
    {
        $ports = [];

        foreach ($this->viteServices as $name) {
            foreach ($this->services[$name]['mappings'] ?? [] as $mapping) {
                if ($mapping['host_ip'] === '127.0.0.1') {
                    array_push($ports, ...$mapping['published']);
                }
            }
        }

        return array_values(array_unique($ports));
    }

    /**
     * Folders of this Mac that $service mounts, in the order the compose
     * file lists them. Relative sources resolve from $projectDirectory, as
     * Compose does. Named volumes have no folder on this Mac and are left out.
     *
     * @return list<BindMount>
     */
    public function bindMounts(string $service, string $projectDirectory): array
    {
        $mounts = [];

        foreach ((array) ($this->raw['services'][$service]['volumes'] ?? []) as $volume) {
            [$source, $target] = match (true) {
                is_string($volume) => array_pad(explode(':', $volume, 3), 2, null),
                is_array($volume) && ($volume['type'] ?? null) === 'bind' => [$volume['source'] ?? null, $volume['target'] ?? null],
                default => [null, null],
            };

            if (! is_string($source) || ! is_string($target) || ! self::isHostPath($source)) {
                continue;
            }

            $mounts[] = new BindMount(self::resolveHostPath($source, $projectDirectory), $target);
        }

        return $mounts;
    }

    /**
     * Whether $service mounts the folder $path of this Mac, or one that
     * contains it.
     */
    public function mountsFolder(string $service, string $path): bool
    {
        return collect($this->bindMounts($service, $path))->contains(fn (BindMount $mount) => $mount->contains($path));
    }

    /**
     * Compose reads a source that starts with `.`, `/` or `~` as a folder
     * of this Mac; anything else names a volume.
     */
    private static function isHostPath(string $source): bool
    {
        return in_array($source[0] ?? '', ['.', '/', '~'], true);
    }

    private static function resolveHostPath(string $source, string $projectDirectory): string
    {
        $source = HomeDirectory::expand($source);

        if (! str_starts_with($source, '/')) {
            $source = FolderPath::normalize($projectDirectory).'/'.$source;
        }

        return FolderPath::normalize($source);
    }

    /**
     * Hostname Caddy uses to reach $service on the shared network. The
     * override gives the web service the project's own name as an alias and
     * each extra subdomain `<alias>-<host>` (see NetworkAlias), so they do
     * not depend on how the containers are named.
     */
    public function upstreamHost(string $alias, string $service): string
    {
        foreach ($this->routes as $host => $route) {
            if ($route['service'] === $service) {
                return NetworkAlias::of($alias, $host);
            }
        }

        return $alias;
    }

    /**
     * Extra subdomains resolved to the host:port Caddy proxies them to.
     *
     * @return array<string, array{service: string, upstream: string}>
     */
    public function routeUpstreams(string $alias): array
    {
        $upstreams = [];

        foreach ($this->routes as $host => $route) {
            $upstreams[$host] = ['service' => $route['service'], 'upstream' => NetworkAlias::of($alias, $host).":{$route['port']}"];
        }

        return $upstreams;
    }
}
