<?php

namespace App\Dockyard\Compose;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Slug;

/**
 * Works out how Caddy reaches a project from its compose model: the one
 * Compose resolved, or the files ComposeFiles finds parsed on Dockyard's own
 * (ComposeFallbackReader). The file is never modified: whatever the project
 * needs to be routed (the shared network, a stable alias, freeing ports the
 * router uses) is added by a Compose override that Dockyard generates (see
 * ComposeOverride).
 *
 * The upstream service comes from explicit labels (`dockyard.service: "true"`,
 * `dockyard.port: "8000"`), then a service conventionally named like a web
 * server, then the first one that exposes a port.
 *
 * Other containers (a Vite dev server, a mail catcher…) can get their own
 * subdomain with the `dockyard.host` label: `dockyard.host: vite` on the
 * `vite` service of project `shop` serves it at vite.shop.localhost.
 *
 * @phpstan-import-type ServiceSummary from ComposeReport
 */
final class ComposeInspector
{
    /**
     * Service names Compose accepts, minus a leading hyphen: the name is
     * passed to `docker compose` as an argument, where it would be read as
     * an option.
     */
    private const SERVICE_NAME = '/^[a-zA-Z0-9._][a-zA-Z0-9._-]*\z/';

    private const WEB_NAMES = ['web', 'app', 'nginx', 'caddy', 'apache', 'httpd', 'server', 'frontend', 'laravel.test', 'php', 'api'];

    public function __construct(
        private readonly string $network,
        private readonly ComposeFiles $files = new ComposeFiles,
        private readonly ComposeFallbackReader $reader = new ComposeFallbackReader,
    ) {}

    /**
     * Read the compose files of the folder $path, with its project override
     * on top (ComposeFiles::withProjectOverride()). A missing or unreadable
     * file gives a report with the error instead of an exception.
     *
     * @param  int|null  $fallbackPort  the upstream port when no label or common port gives one (the stack's default)
     * @param  string|null  $file  compose file to read instead of the ones in $path (e.g. a generated one)
     */
    public function inspect(string $path, ?int $fallbackPort = null, ?string $file = null): ComposeReport
    {
        $variables = $this->files->variables($path);
        $files = $file !== null ? [$file] : $this->files->composeFiles($path, $variables);
        $files = $this->files->withProjectOverride($path, array_values(array_filter($files, is_file(...))));

        if ($files === []) {
            return new ComposeReport(null, [new Message('No compose file found (expected one of: :files).', ['files' => implode(', ', ComposeFiles::FILES)])], [], [], null, null);
        }

        return $this->readFiles($path, $files, $variables, $fallbackPort);
    }

    /**
     * Read $files on Dockyard's own, merged in order as Compose merges them:
     * maps key by key, lists one after the other, any other value replaced.
     *
     * @param  non-empty-list<string>  $files
     * @param  int|null  $fallbackPort  the upstream port when no label or common port gives one (the stack's default)
     */
    public function inspectFiles(string $path, array $files, ?int $fallbackPort = null, ?Message $approximation = null): ComposeReport
    {
        return $this->readFiles($path, $files, $this->files->variables($path), $fallbackPort, $approximation);
    }

    /**
     * inspectFiles() with the variables of the folder's `.env` already read.
     *
     * @param  non-empty-list<string>  $files
     * @param  array<string, string>  $variables
     */
    private function readFiles(string $path, array $files, array $variables, ?int $fallbackPort, ?Message $approximation = null): ComposeReport
    {
        try {
            $merged = $this->reader->read($files);
        } catch (DockyardException $e) {
            return new ComposeReport($files[0], [$e->reason], [], [], null, null, approximation: $approximation);
        }

        return $this->report($path, $files[0], $merged, $variables, $fallbackPort, $approximation);
    }

    /**
     * Read $yaml as if it were already the compose file $file of the folder
     * $path, with the folder's project override on top, so it can be
     * checked before it is written.
     *
     * @param  int|null  $fallbackPort  the upstream port when no label or common port gives one (the stack's default)
     */
    public function inspectContents(string $path, string $file, string $yaml, ?int $fallbackPort = null): ComposeReport
    {
        try {
            $compose = $this->withProjectOverride($path, $this->reader->readContents($yaml));
        } catch (DockyardException $e) {
            return new ComposeReport($file, [$e->reason], [], [], null, null);
        }

        return $this->inspectModel($path, $file, $compose, $fallbackPort);
    }

    /**
     * Like inspectContents(), but YAML that is not a mapping with services
     * under `services:` throws instead of giving a report with the error.
     *
     * @param  int|null  $fallbackPort  the upstream port when no label or common port gives one (the stack's default)
     *
     * @throws DockyardException
     */
    public function inspectValidContents(string $path, string $file, string $yaml, ?int $fallbackPort = null): ComposeReport
    {
        return $this->inspectModel($path, $file, $this->withProjectOverride($path, $this->reader->readValidContents($yaml)), $fallbackPort);
    }

    /**
     * $compose with the project override of the folder $path merged on top,
     * when it has one.
     *
     * @param  array<array-key, mixed>  $compose
     * @return array<array-key, mixed>
     *
     * @throws DockyardException when the project override is not a YAML mapping
     */
    private function withProjectOverride(string $path, array $compose): array
    {
        $override = $this->files->projectOverride($path);

        return $override !== null ? $this->reader->read([$override], $compose) : $compose;
    }

    /**
     * Read a compose model already parsed: the one Compose resolved
     * (ComposeResolver) or a file Dockyard parsed on its own. $file is the
     * first compose file of the project, the one the report names;
     * $approximation, why Compose did not resolve it when it was asked to.
     *
     * @param  array<array-key, mixed>  $compose
     * @param  int|null  $fallbackPort  the upstream port when no label or common port gives one (the stack's default)
     */
    public function inspectModel(string $path, string $file, array $compose, ?int $fallbackPort = null, ?Message $approximation = null, bool $resolved = false): ComposeReport
    {
        return $this->report($path, $file, $compose, $this->files->variables($path), $fallbackPort, $approximation, $resolved);
    }

    /**
     * inspectModel() with the variables of the folder's `.env` already read.
     *
     * @param  array<array-key, mixed>  $compose
     * @param  array<string, string>  $variables
     */
    private function report(string $path, string $file, array $compose, array $variables, ?int $fallbackPort, ?Message $approximation = null, bool $resolved = false): ComposeReport
    {
        $errors = [];
        $warnings = [];
        $networkKey = $this->networkKey($compose);
        $services = [];

        foreach ((array) ($compose['services'] ?? []) as $name => $definition) {
            if (preg_match(self::SERVICE_NAME, (string) $name) !== 1) {
                $errors[] = new Message('The service name `:service` is not valid: use letters, digits, dots, underscores and hyphens, and do not start with a hyphen.', ['service' => (string) $name]);

                continue;
            }

            $definition = is_array($definition) ? $definition : [];
            $networks = $this->serviceNetworks($definition);
            $labels = $this->labels($definition);
            $mappings = array_map(
                fn (mixed $entry) => PortMapping::parse($entry, $variables),
                array_values((array) ($definition['ports'] ?? [])),
            );

            if (isset($labels['dockyard.port']) && PortMapping::port($labels['dockyard.port']) === null) {
                $errors[] = new Message('The `dockyard.port` label of `:service` must be a port between 1 and 65535.', ['service' => $name]);
            }

            $services[(string) $name] = [
                'image' => $definition['image'] ?? (isset($definition['build']) ? 'build' : null),
                'ports' => $this->containerPorts($definition, $mappings),
                'mappings' => array_map(fn (PortMapping $mapping) => ['published' => $mapping->published, 'targets' => $mapping->targets, 'host_ip' => $mapping->hostIp], $mappings),
                'networks' => $networks,
                'label_port' => isset($labels['dockyard.port']) ? PortMapping::port($labels['dockyard.port']) : null,
                'label_service' => filter_var($labels['dockyard.service'] ?? false, FILTER_VALIDATE_BOOL),
                'label_host' => isset($labels['dockyard.host']) ? strtolower(trim($labels['dockyard.host'])) : null,
                'label_vite' => filter_var($labels['dockyard.vite'] ?? false, FILTER_VALIDATE_BOOL),
                'network_mode' => isset($definition['network_mode']) ? (string) $definition['network_mode'] : null,
            ];
        }

        if ((array) ($compose['services'] ?? []) === []) {
            $errors[] = new Message('The compose file does not define any services.');
        }

        $suggested = $this->suggestService($services);
        $port = $suggested ? ComposeReport::portOf($services[$suggested]) ?? $fallbackPort : null;

        if ($suggested && $port === null) {
            $warnings[] = new Message('Could not determine the HTTP port of `:service`. Set the `dockyard.port` label or choose a port manually.', ['service' => $suggested]);
        }

        ['routes' => $routes, 'warnings' => $routeWarnings] = $this->routes($services, $suggested);
        $warnings = [...$warnings, ...$routeWarnings, ...$this->isolatedViteWarnings($services)];

        return new ComposeReport(
            file: $file,
            errors: $errors,
            warnings: $warnings,
            services: $services,
            suggestedService: $suggested,
            suggestedPort: $port,
            routes: $routes,
            networkKey: $networkKey,
            raw: $compose,
            resolved: $resolved,
            approximation: $approximation,
        );
    }

    /**
     * Subdomains declared with the `dockyard.host` label, keyed by host label,
     * and a warning for each label that cannot be routed.
     *
     * @param  array<string, ServiceSummary>  $services
     * @return array{routes: array<string, array{service: string, port: int}>, warnings: list<Message>}
     */
    private function routes(array $services, ?string $main): array
    {
        $routes = [];
        $warnings = [];

        foreach ($services as $name => $service) {
            $host = $service['label_host'];

            if ($host === null || $name === $main) {
                continue;
            }

            if (! Slug::isValid($host)) {
                $warnings[] = new Message('The `dockyard.host` label of `:service` must be a single DNS label (letters, digits and hyphens), e.g. `vite`.', ['service' => $name]);

                continue;
            }

            if ($service['network_mode'] !== null) {
                $warnings[] = ComposeReport::isolated((string) $name, $service['network_mode']);

                continue;
            }

            if (isset($routes[$host])) {
                $warnings[] = new Message('`:service` and `:other` both use `dockyard.host: :host`; only the first one is routed.', ['service' => $name, 'other' => $routes[$host]['service'], 'host' => $host]);

                continue;
            }

            $port = ComposeReport::portOf($service);

            if ($port === null) {
                $warnings[] = new Message('Could not determine the port of `:service`. Set the `dockyard.port` label.', ['service' => $name]);

                continue;
            }

            $routes[$host] = ['service' => (string) $name, 'port' => $port];
        }

        return ['routes' => $routes, 'warnings' => $warnings];
    }

    /**
     * A warning for each `dockyard.vite` service that cannot join the
     * shared network.
     *
     * @param  array<string, ServiceSummary>  $services
     * @return list<Message>
     */
    private function isolatedViteWarnings(array $services): array
    {
        $warnings = [];

        foreach ($services as $name => $service) {
            if ($service['label_vite'] && $service['network_mode'] !== null) {
                $warnings[] = ComposeReport::isolated((string) $name, $service['network_mode']);
            }
        }

        return $warnings;
    }

    /**
     * Key under top-level `networks` that already maps to the shared network.
     *
     * @param  array<array-key, mixed>  $compose
     */
    private function networkKey(array $compose): ?string
    {
        foreach ((array) ($compose['networks'] ?? []) as $key => $definition) {
            $name = is_array($definition) ? ($definition['name'] ?? $key) : $key;

            if ($name === $this->network || $key === $this->network) {
                return (string) $key;
            }
        }

        return null;
    }

    /**
     * Names of the networks a service joins, written as a list or as a map.
     *
     * @param  array<array-key, mixed>  $definition
     * @return list<string>
     */
    private function serviceNetworks(array $definition): array
    {
        $networks = $definition['networks'] ?? [];

        return array_map('strval', array_is_list((array) $networks) ? (array) $networks : array_keys((array) $networks));
    }

    /**
     * A service's labels by name, written as a map or as a `key=value` list.
     *
     * @param  array<array-key, mixed>  $definition
     * @return array<string, string>
     */
    private function labels(array $definition): array
    {
        $labels = $definition['labels'] ?? [];

        if (! array_is_list((array) $labels)) {
            return array_map('strval', (array) $labels);
        }

        $parsed = [];

        foreach ((array) $labels as $label) {
            [$key, $value] = array_pad(explode('=', (string) $label, 2), 2, '');
            $parsed[$key] = $value;
        }

        return $parsed;
    }

    /**
     * Ports the service listens on inside its container, from `expose:` and
     * from the first target of each `ports:` entry.
     *
     * @param  array<array-key, mixed>  $definition
     * @param  list<PortMapping>  $mappings  its `ports:` entries
     * @return list<int>
     */
    private function containerPorts(array $definition, array $mappings): array
    {
        $ports = [];

        foreach ((array) ($definition['expose'] ?? []) as $port) {
            $ports[] = PortMapping::port(explode('-', explode('/', (string) $port)[0])[0]);
        }

        foreach ($mappings as $mapping) {
            $ports[] = $mapping->targets[0] ?? null;
        }

        return array_values(array_unique(array_filter($ports)));
    }

    /**
     * The service Caddy proxies the project's domain to: the one labelled
     * `dockyard.service`, else one with a web server's name, else the first
     * that exposes a port, else the first. Services with their own subdomain
     * are left out unless every service has one, and so are the ones with
     * `network_mode` unless every service has it.
     *
     * @param  array<string, ServiceSummary>  $services
     */
    private function suggestService(array $services): ?string
    {
        // A service with network_mode cannot join the shared network.
        $reachable = array_keys(array_filter($services, fn (array $service) => $service['network_mode'] === null));
        $candidates = $reachable !== [] ? $reachable : array_keys($services);

        foreach ($candidates as $name) {
            if ($services[$name]['label_service'] ?? false) {
                return $name;
            }
        }

        // Services with their own subdomain are never the main upstream.
        $withoutSubdomain = array_values(array_filter($candidates, fn ($name) => ($services[$name]['label_host'] ?? null) === null));

        if ($withoutSubdomain !== []) {
            $candidates = $withoutSubdomain;
        }

        foreach (self::WEB_NAMES as $web) {
            if (in_array($web, $candidates, true)) {
                return $web;
            }
        }

        foreach ($candidates as $name) {
            if (($services[$name]['ports'] ?? []) !== []) {
                return $name;
            }
        }

        return $candidates[0] ?? null;
    }
}
