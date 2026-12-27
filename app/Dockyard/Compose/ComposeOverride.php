<?php

namespace App\Dockyard\Compose;

use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;

/**
 * Builds the Compose override Dockyard applies on top of a project's own file
 * (`docker compose -f <project file> -f <override>`), so the project is never
 * modified. The override:
 *
 *   - attaches the web service to the shared network with the project slug
 *     as alias, each `dockyard.host` service as `<alias>-<host>` and each
 *     `dockyard.vite` service as `<alias>-<service>` (the thumbnail capture
 *     reaches the Vite dev server through it, see viteForwards()), both
 *     shortened by NetworkAlias when they would not fit in a DNS label;
 *   - keeps those services on the project's default network when the
 *     project file did not list networks (adding one would drop it) or
 *     listed it;
 *   - removes published ports the router needs (80/443 by default), which
 *     would otherwise make the project fail to start, and moves or stops
 *     publishing the host ports the user chose to, so two projects that
 *     publish the same one can run at once;
 *   - when the service has HTTPS, gives each `dockyard.vite` service the
 *     site's certificate through the variables laravel-vite-plugin reads
 *     (`VITE_DEV_SERVER_CERT`/`KEY`, host from `APP_URL`), so the dev server
 *     answers on https://<domain>:<port> like Herd's `detectTls`;
 *   - for Laravel projects with HTTPS, tells the web service so (HTTPS):
 *     requests reach it over plain http from the router;
 *   - for Laravel projects, mounts Dockyard's shell profile (the `artisan`
 *     function and colors) in each service that mounts the project folder;
 *   - with a compose file Dockyard generated, labels its named volumes
 *     (GENERATED_VOLUME), so they can be found once the project is gone
 *     (LeftoverVolumes), and runs its Node services with the ids of this
 *     Mac's user, after giving them the `node_modules` volume
 *     (NodeServices);
 *   - when the engine does not report the files that change on this Mac,
 *     makes the Vite services look for them, also in a compose file of the
 *     user's (POLLING).
 *
 * @phpstan-import-type Mapping from ComposeReport
 * @phpstan-import-type ServiceSummary from ComposeReport
 */
final class ComposeOverride
{
    public function __construct(private readonly string $network) {}

    private const VITE_TLS = '/dockyard/tls';

    public const SHELL_PROFILE = '/etc/profile.d/dockyard.sh';

    /** The label of the named volumes of a compose file Dockyard generated. */
    public const GENERATED_VOLUME = 'dev.dockyard.generated';

    /**
     * The variables that make Vite look at the files every 300 ms instead of
     * waiting for an event. They win over what vite.config says. Every 100,
     * as it does by default, takes most of a core in a new Laravel project;
     * every 300, half, almost all of it for vendor/.
     */
    private const POLLING = ['CHOKIDAR_USEPOLLING' => '1', 'CHOKIDAR_INTERVAL' => '300'];

    /**
     * What a server that ends TLS itself gives PHP. With it Laravel writes
     * its links and forms with https:// without trusting the router's
     * headers; without it, browsers warn about them or block them.
     */
    private const HTTPS = ['HTTPS' => 'on'];

    /**
     * The override of $report, which must come from
     * ProjectServices::configure(), so it applies the user's choices.
     *
     * @param  list<int>  $reservedPorts  host ports owned by the router
     * @param  array{domain: string, cert: string, key: string}|null  $tls  the site's certificate, when it has HTTPS
     * @param  array{profile: string, services: list<string>}|null  $shell  the shell profile and the services that get it
     * @param  bool  $generated  whether Dockyard generated the compose file
     * @param  array{ids: string, services: non-empty-array<string, array{image: string, command: list<string>|null}>}|null  $node  the `uid:gid` of this Mac's user and the services that run with it (NodeServices::runnableAsHost())
     * @param  bool  $polls  whether the Vite services have to look for changes themselves (ContainerRuntime::reportsFileChanges())
     * @param  bool  $https  whether the web service has to be told that its site has HTTPS
     */
    public function render(ComposeReport $report, string $alias, ?string $upstream, array $reservedPorts, ?array $tls = null, ?array $shell = null, bool $generated = false, ?array $node = null, bool $polls = false, bool $https = false): string
    {
        $report->assertConfigured();
        $key = $report->networkKey ?? $this->network;
        $services = [];

        $attach = [];

        if ($upstream !== null && isset($report->services[$upstream])) {
            $attach[$upstream] = [$alias];
        }

        foreach ($report->routes as $host => $route) {
            $attach[$route['service']][] = NetworkAlias::of($alias, $host);
        }

        foreach ($report->viteServices as $service) {
            $attach[$service][] = NetworkAlias::of($alias, $service);
        }

        foreach ($attach as $service => $aliases) {
            // Compose refuses networks next to network_mode; the report warns about it.
            if ($report->services[$service]['network_mode'] !== null) {
                continue;
            }

            $networks = $this->keepsDefaultNetwork($report->services[$service]['networks']) ? ['default' => new \ArrayObject] : [];
            $networks[$key] = ['aliases' => array_values(array_unique($aliases))];
            $services[$service]['networks'] = $networks;
        }

        foreach ($report->services as $service => $definition) {
            $ports = $this->ports($report, (string) $service, $reservedPorts);

            if ($ports !== null) {
                $services[$service]['ports'] = $ports === [] ? new TaggedValue('reset', []) : new TaggedValue('override', $ports);
            }
        }

        if ($tls !== null) {
            foreach ($report->viteServices as $service) {
                $services[$service] = ($services[$service] ?? []) + $this->viteTls($tls);
            }
        }

        foreach ($shell['services'] ?? [] as $service) {
            if (isset($report->services[$service])) {
                $services[$service]['volumes'][] = "{$shell['profile']}:".self::SHELL_PROFILE.':ro';
            }
        }

        if ($node !== null) {
            $services = $this->asHostUser($services, $node);
        }

        // A Vite draft has no label: it is the site itself.
        foreach ($polls ? array_unique([...$report->viteServices, ...array_keys($node['services'] ?? [])]) : [] as $service) {
            $services = $this->withVariables($services, $report, $service, self::POLLING);
        }

        if ($https && $upstream !== null && isset($report->services[$upstream])) {
            $services = $this->withVariables($services, $report, $upstream, self::HTTPS);
        }

        $override = [
            'services' => $services === [] ? new \ArrayObject : $services,
            'networks' => [$key => ['name' => $this->network, 'external' => true]],
        ];

        $volumes = $generated ? $this->generatedVolumes($report) : [];

        if ($volumes !== []) {
            $override['volumes'] = $volumes;
        }

        return "# Managed by Dockyard: applied on top of {$this->fileName($report)} with `-f`. Your file is never modified.\n"
            .Yaml::dump($override, 8, 2, Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    }

    /**
     * $services with the ones of $node running as this Mac's user, once a
     * service that ends gave them the `node_modules` volume: Docker creates
     * it as root's, and `user:` alone would leave one that exists like that.
     * That user has no home in the image, so npm gets one it can write in.
     *
     * @param  array<string, array<string, mixed>>  $services
     * @param  array{ids: string, services: non-empty-array<string, array{image: string, command: list<string>|null}>}  $node
     * @return array<string, array<string, mixed>>
     */
    private function asHostUser(array $services, array $node): array
    {
        foreach ($node['services'] as $service => $definition) {
            $services[$service]['user'] = $node['ids'];
            $services[$service]['environment']['HOME'] = '/tmp';
            $services[$service]['depends_on'] = [NodeServices::OWNER => ['condition' => 'service_completed_successfully']];

            if ($definition['command'] !== null) {
                $services[$service]['command'] = $definition['command'];
            }
        }

        $services[NodeServices::OWNER] = [
            'image' => reset($node['services'])['image'],
            'user' => '0:0',
            'network_mode' => 'none',
            'command' => ['chown', '-R', $node['ids'], '/node_modules'],
            'volumes' => [NodeServices::VOLUME.':/node_modules'],
        ];

        return $services;
    }

    /**
     * $services with $variables in the environment of $service, or as they
     * are when the compose file already sets one of them: the override would
     * win over it.
     *
     * @param  array<string, array<string, mixed>>  $services
     * @param  non-empty-array<string, string>  $variables
     * @return array<string, array<string, mixed>>
     */
    private function withVariables(array $services, ComposeReport $report, string $service, array $variables): array
    {
        $own = (array) ($report->raw['services'][$service]['environment'] ?? []);
        $names = array_is_list($own) ? array_map(fn (mixed $variable) => explode('=', (string) $variable)[0], $own) : array_keys($own);

        if (array_intersect(array_keys($variables), $names) === []) {
            $services[$service]['environment'] = ($services[$service]['environment'] ?? []) + $variables;
        }

        return $services;
    }

    /**
     * The label of each named volume the compose file creates. A volume it
     * declares `external` belongs to someone else and is left alone.
     *
     * @return array<string, array{labels: array<string, string>}>
     */
    private function generatedVolumes(ComposeReport $report): array
    {
        $volumes = [];

        foreach ((array) ($report->raw['volumes'] ?? []) as $name => $definition) {
            $external = is_array($definition) && ! empty($definition['external']);

            if (! $external) {
                $volumes[(string) $name] = ['labels' => [self::GENERATED_VOLUME => 'true']];
            }
        }

        return $volumes;
    }

    /**
     * Ports the override frees, keyed by service, for display.
     *
     * @param  list<int>  $reservedPorts
     * @return array<string, list<int>>
     */
    public function freedPorts(ComposeReport $report, array $reservedPorts): array
    {
        $freed = [];

        foreach ($report->services as $service => $definition) {
            $published = array_merge([], ...array_column($this->blockedEntries($definition, $reservedPorts), 'published'));
            $ports = array_values(array_unique(array_intersect($published, $reservedPorts)));

            if ($ports !== []) {
                $freed[$service] = $ports;
            }
        }

        return $freed;
    }

    /**
     * Loopback forwards for the thumbnail capture. Chromium resolves every
     * *.localhost host (and localhost) to its own loopback, so the page's Vite
     * assets (public/hot points to a published port) would never load: each
     * port a `dockyard.vite` service publishes is forwarded to that service on
     * the shared network instead.
     *
     * @return list<string> `<published port>:<alias>:<container port>`
     */
    public function viteForwards(ComposeReport $report, string $alias): array
    {
        $forwards = [];

        foreach ($report->viteServices as $service) {
            foreach ($report->services[$service]['mappings'] as $mapping) {
                // A range has no single port to forward.
                if (count($mapping['published']) === 1 && count($mapping['targets']) === 1) {
                    $forwards[] = "{$mapping['published'][0]}:".NetworkAlias::of($alias, $service).":{$mapping['targets'][0]}";
                }
            }
        }

        return array_values(array_unique($forwards));
    }

    /**
     * The `ports:` entries $service keeps once the override applies: without
     * the ones that publish a host port of the router, and with the user's
     * choices (ComposeReport::$publishedPorts) for the others. Null when
     * nothing changes, so the service's own entries stay as they are.
     *
     * @param  list<int>  $reservedPorts
     * @return list<mixed>|null
     */
    private function ports(ComposeReport $report, string $service, array $reservedPorts): ?array
    {
        $chosen = $report->publishedPorts[$service] ?? [];
        $entries = array_values((array) ($report->raw['services'][$service]['ports'] ?? []));
        $changed = false;
        $kept = [];

        foreach ($report->services[$service]['mappings'] as $position => $mapping) {
            $entry = $entries[$position] ?? null;
            $port = count($mapping['published']) === 1 ? $mapping['published'][0] : null;

            if (ComposeReport::publishesReserved($mapping, $reservedPorts)) {
                $changed = true;
            } elseif ($port !== null && array_key_exists($port, $chosen)) {
                $changed = true;

                if ($chosen[$port] !== null) {
                    $kept[] = $this->republished($entry, $mapping, $chosen[$port]);
                }
            } else {
                $kept[] = $entry;
            }
        }

        return $changed ? $kept : null;
    }

    /**
     * A `ports:` entry that publishes on $port instead, in the long syntax.
     *
     * @param  Mapping  $mapping
     * @return array<string, mixed>
     */
    private function republished(mixed $entry, array $mapping, int $port): array
    {
        if (is_array($entry)) {
            return [...$entry, 'published' => (string) $port];
        }

        $protocol = str_contains((string) $entry, '/') ? substr((string) $entry, strrpos((string) $entry, '/') + 1) : null;

        return array_filter([
            'target' => $mapping['targets'][0] ?? null,
            'published' => (string) $port,
            'host_ip' => $mapping['host_ip'],
            'protocol' => $protocol,
        ], fn (mixed $value) => $value !== null);
    }

    /**
     * Whether the service is on the project's default network: it lists
     * no networks (Compose then adds it), or lists it. A model Compose
     * resolved always lists it, so the override names it either way.
     *
     * @param  list<string>  $networks
     */
    private function keepsDefaultNetwork(array $networks): bool
    {
        return $networks === [] || in_array('default', $networks, true);
    }

    /**
     * The `ports:` entries of a service that publish a host port the router
     * uses, keyed by their position in the list.
     *
     * @param  ServiceSummary  $definition
     * @param  list<int>  $reservedPorts
     * @return array<int, Mapping>
     */
    private function blockedEntries(array $definition, array $reservedPorts): array
    {
        return array_filter($definition['mappings'], fn (array $mapping) => ComposeReport::publishesReserved($mapping, $reservedPorts));
    }

    /**
     * Vite resolves the `APP_URL` host to listen on it: mapping it to 0.0.0.0
     * makes it listen on every interface, so the published port reaches it.
     * Only the site's certificate and key are mounted, never the CA.
     *
     * @param  array{domain: string, cert: string, key: string}  $tls
     * @return array{environment: array<string, string>, extra_hosts: list<string>, volumes: list<string>}
     */
    private function viteTls(array $tls): array
    {
        return [
            'environment' => [
                'APP_URL' => "https://{$tls['domain']}",
                'VITE_DEV_SERVER_CERT' => self::VITE_TLS.'/cert.pem',
                'VITE_DEV_SERVER_KEY' => self::VITE_TLS.'/key.pem',
            ],
            'extra_hosts' => ["{$tls['domain']}:0.0.0.0"],
            'volumes' => [
                "{$tls['cert']}:".self::VITE_TLS.'/cert.pem:ro',
                "{$tls['key']}:".self::VITE_TLS.'/key.pem:ro',
            ],
        ];
    }

    private function fileName(ComposeReport $report): string
    {
        return $report->file ? basename($report->file) : 'the compose file';
    }
}
