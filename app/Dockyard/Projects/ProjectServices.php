<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Compose\NetworkAlias;
use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Settings;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\ServiceChoice;
use App\Dockyard\Support\ServiceSource;
use App\Dockyard\Support\Slug;
use App\Models\Addon;
use App\Models\Project;
use App\Models\ProjectService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * The settings of each service of a project, kept in `project_services`
 * with where they come from. Each source wins over the next: what the user
 * chose (in the app or with `dockyard service set`), the `dockyard.*`
 * labels of the compose file, and what Dockyard detects.
 *
 * remember() keeps the rows in step with the compose file and never
 * overwrites a choice of the user; configure() turns the rows and the
 * labels into the routing Dockyard writes (subdomains and Vite servers).
 * The rows also remember which services the user stopped by hand
 * (markStopped()).
 *
 * @phpstan-import-type ServiceSummary from ComposeReport
 * @phpstan-import-type Route from ComposeReport
 * @phpstan-import-type Mapping from ComposeReport
 * @phpstan-import-type ServiceRow from ServiceChoice
 */
final class ProjectServices
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Save what $report says of each service of the project, and forget the
     * ones the compose file no longer has: one the user configured keeps its
     * settings, but not the mark of having been stopped by hand. A compose
     * file that is missing or not valid changes nothing: its services are
     * not known.
     */
    public function remember(Project $project, ComposeReport $report): void
    {
        if (! $report->isValid()) {
            return;
        }

        $project->getConnection()->transaction(function () use ($project, $report): void {
            $kept = $project->services()->get()->keyBy('name');

            foreach ($report->services as $name => $summary) {
                $name = (string) $name;
                $service = $kept->get($name) ?? $project->services()->make(['name' => $name]);

                if (! $this->isComposeOwned($service)) {
                    continue;
                }

                // save() writes only what changed, so reading the same compose
                // again leaves the database (and its data_version) untouched.
                $service->fill($this->settings($report, $name, $summary))->save();
            }

            [$forgotten, $configured] = $kept
                ->reject(fn (ProjectService $service) => isset($report->services[$service->name]))
                ->partition($this->isComposeOwned(...));

            if ($forgotten->isNotEmpty()) {
                $project->services()->whereKey($forgotten->modelKeys())->delete();
            }

            $configured->each(fn (ProjectService $service) => $service->update(['stopped_by_user' => false]));
        });

        $project->unsetRelation('servicesStoppedByUser');
    }

    /**
     * Remember that the user stopped $service by hand.
     */
    public function markStopped(Project $project, string $service): void
    {
        $project->services()
            ->firstOrCreate(['name' => $service], ['source' => ServiceSource::Detected])
            ->update(['stopped_by_user' => true]);
        $project->unsetRelation('servicesStoppedByUser');
    }

    /**
     * Forget that the user stopped $services by hand: they started again.
     *
     * @param  list<string>  $services
     */
    public function forgetStopped(Project $project, array $services): void
    {
        $project->servicesStoppedByUser()->whereIn('name', $services)->update(['stopped_by_user' => false]);
        $project->unsetRelation('servicesStoppedByUser');
    }

    /**
     * Forget every service the user stopped by hand: the whole project
     * started again.
     */
    public function forgetEveryStopped(Project $project): void
    {
        $project->servicesStoppedByUser()->update(['stopped_by_user' => false]);
        $project->unsetRelation('servicesStoppedByUser');
    }

    /**
     * $report with the routing the project's settings give: the subdomains
     * and Vite servers the user chose, and the labels' ones for the
     * services the user left alone. It warns about a service the user
     * configured that the compose file no longer has, a web service that
     * is gone and a routed service that cannot join the shared network.
     * A compose file that is missing or not valid is only marked configured.
     */
    public function configure(Project $project, ComposeReport $report): ComposeReport
    {
        if (! $report->isValid()) {
            return $report->withConfiguration($report->routes, $report->viteServices, [], $report->publishedPorts);
        }

        $rows = $project->services()->orderBy('id')->get()->keyBy('name');
        ['routes' => $routes, 'warnings' => $warnings] = $this->chosenRoutes($rows, $report);

        foreach ($report->labelRoutes as $host => $route) {
            if ($this->isChosen($rows->get($route['service']))) {
                continue;
            }

            if (isset($routes[$host])) {
                $warnings[] = new Message('`:service` and `:other` both use the subdomain :host; only `:other` is routed.', ['service' => $route['service'], 'other' => $routes[$host]['service'], 'host' => $host]);

                continue;
            }

            $routes[$host] = $route;
        }

        $vite = ComposeReport::reachableVite($report->services, function (string $name, array $summary) use ($rows): bool {
            $row = $rows->get($name);

            return $this->isChosen($row) ? (bool) $row?->is_vite : $summary['label_vite'];
        });

        $warnings = [...$warnings, ...$this->missingServiceWarnings($rows, $report)];

        return $report->withConfiguration($routes, $vite, $warnings, $this->publishedPorts($rows));
    }

    /**
     * Publish host port $port of $service on $to instead, or stop publishing
     * it with null; $to equal to $port forgets the choice. It is applied in
     * Dockyard's override the next time the project is published, which
     * can only do it for a port published alone and not used by the router.
     * $report must come from configure(), so it knows the user's choices.
     *
     * @throws DockyardException when the service does not publish $port, or moves it while it is inside a range or the router uses $port or $to, $to is not a port or the project already publishes $to
     */
    public function choosePort(Project $project, ComposeReport $report, string $service, int $port, ?int $to): void
    {
        $report->assertConfigured();
        $mapping = $this->publishedMapping($report, $service, $port);

        if ($to !== $port) {
            $this->assertCanMovePort($mapping, $service, $port);
        }

        if ($to !== null && $to !== $port) {
            $this->assertCanPublishOn($report, $service, $port, $to);
        }

        $row = $project->services()->firstOrCreate(['name' => $service], ['source' => ServiceSource::Detected]);
        $choices = (array) $row->published_ports;
        unset($choices[$port]);

        if ($to !== $port) {
            $choices[$port] = $to;
        }

        $row->update(['published_ports' => $choices === [] ? null : $choices]);
    }

    /**
     * The mapping of $service that publishes $port.
     *
     * @return Mapping
     *
     * @throws DockyardException when $service does not publish $port
     */
    private function publishedMapping(ComposeReport $report, string $service, int $port): array
    {
        $mapping = Arr::first($report->services[$service]['mappings'] ?? [], fn (array $mapping) => in_array($port, $mapping['published'], true));

        if ($mapping === null) {
            throw new DockyardException('`:service` does not publish the port :port.', ['service' => $service, 'port' => $port]);
        }

        return $mapping;
    }

    /**
     * Refuse a new choice for $port that the override would not apply:
     * $mapping publishes it inside a range, or it is a port of the router,
     * which the override already frees. Forgetting a choice is never
     * refused, so one saved before either became true can be undone.
     *
     * @param  Mapping  $mapping
     *
     * @throws DockyardException
     */
    private function assertCanMovePort(array $mapping, string $service, int $port): void
    {
        if (count($mapping['published']) > 1) {
            throw new DockyardException('`:service` publishes the port :port inside a range, which Dockyard cannot move.', ['service' => $service, 'port' => $port]);
        }

        if (in_array($port, $this->settings->routerPorts(), true)) {
            throw new DockyardException('The router uses the port :port, so Dockyard already stops `:service` from publishing it.', ['service' => $service, 'port' => $port]);
        }
    }

    /**
     * Refuse to publish $port of $service on $to when $to is not a port, the
     * router uses it or the project already publishes it elsewhere.
     *
     * @throws DockyardException
     */
    private function assertCanPublishOn(ComposeReport $report, string $service, int $port, int $to): void
    {
        Upstream::assertPort($to);

        $reserved = $this->settings->routerPorts();

        if (in_array($to, $reserved, true)) {
            throw new DockyardException('The router uses the port :port. Choose another port.', ['port' => $to]);
        }

        foreach ($report->hostPorts($reserved) as $entry) {
            $isItself = $entry['service'] === $service && $entry['port'] === $port;

            if (! $isItself && $entry['published'] === $to) {
                throw new DockyardException('`:other` already publishes the port :port in this project. Choose another port.', ['other' => $entry['service'], 'port' => $to]);
            }
        }
    }

    /**
     * The host ports the user moved or stopped publishing, by service.
     *
     * @param  Collection<string, ProjectService>  $rows
     * @return array<string, array<int, int|null>>
     */
    private function publishedPorts(Collection $rows): array
    {
        $chosen = [];

        foreach ($rows as $name => $row) {
            foreach ((array) $row->published_ports as $port => $to) {
                $chosen[(string) $name][(int) $port] = $to === null ? null : (int) $to;
            }
        }

        return $chosen;
    }

    /**
     * Every service of the project as Dockyard routes it, in the order of
     * the compose file, then the ones the user configured that the compose
     * file no longer has. $report must come from configure().
     *
     * @return list<ServiceRow>
     */
    public function list(Project $project, ComposeReport $report): array
    {
        $report->assertConfigured();
        $rows = $project->services()->get()->keyBy('name');
        $web = $rows->first(fn (ProjectService $row) => $row->is_web);
        $list = [];

        foreach ($report->services as $name => $summary) {
            $name = (string) $name;
            $row = $rows->get($name);
            $host = $this->routedHost($report, $name);
            $isWeb = $web?->name === $name;

            $list[] = [
                'name' => $name,
                'is_web' => $isWeb,
                'host' => $host,
                'port' => match (true) {
                    $isWeb => $web->port,
                    $host !== null => $report->routes[$host]['port'],
                    default => $row->port ?? $report->declaredPort($name),
                },
                'is_vite' => in_array($name, $report->viteServices, true),
                'source' => $row->source ?? ServiceSource::Detected,
                'in_compose' => true,
                'network_mode' => $summary['network_mode'],
            ];
        }

        foreach ($rows as $row) {
            if ($row->source === ServiceSource::User && ! isset($report->services[$row->name])) {
                $list[] = [
                    'name' => $row->name,
                    'is_web' => $row->is_web,
                    'host' => $row->host,
                    'port' => $row->port,
                    'is_vite' => $row->is_vite,
                    'source' => $row->source,
                    'in_compose' => false,
                    'network_mode' => null,
                ];
            }
        }

        return $list;
    }

    /**
     * Refuse $choice for $service before anything is saved: the service
     * must be in the compose file, the subdomain a free DNS label, the port
     * a TCP port, and a service with `network_mode` cannot be routed. The
     * alias the subdomain or the Vite server gives the service on the
     * shared network must not be another project, one of its services or
     * an add-on.
     * $report must come from configure(). Returns the choice cleaned up
     * (the web service has no subdomain).
     *
     * @throws DockyardException
     */
    public function validate(Project $project, ComposeReport $report, string $service, ServiceChoice $choice): ServiceChoice
    {
        $report->assertConfigured();

        if (! isset($report->services[$service])) {
            throw new DockyardException('The compose file has no service named [:service].', ['service' => $service]);
        }

        $host = $choice->web ? null : $this->cleanHost($choice->host);
        $networkMode = $report->services[$service]['network_mode'];

        if ($networkMode !== null && ($choice->web || $host !== null)) {
            throw new DockyardException(ComposeReport::isolated($service, $networkMode));
        }

        if ($host !== null) {
            $this->assertHostAvailable($report, $service, $host);
        }

        $aliases = [];

        if ($host !== null) {
            $aliases[NetworkAlias::of($project->slug, $host)] = $service;
        }

        if ($choice->vite) {
            $aliases[NetworkAlias::of($project->slug, $service)] = $service;
        }

        $this->assertAliasesAvailable($aliases, except: $project);

        if ($choice->port !== null) {
            Upstream::assertPort($choice->port);
        }

        $web = $choice->web || $project->webService?->name === $service;

        return new ServiceChoice($web, $host, $choice->port, $choice->vite);
    }

    /**
     * Save $choice, already validated, as the user's for $service. The web
     * service keeps a port: the one chosen, the one it had, or the one the
     * compose file declares.
     *
     * @throws DockyardException when the web service has no port to keep
     */
    public function choose(Project $project, ComposeReport $report, string $service, ServiceChoice $choice): void
    {
        $project->getConnection()->transaction(function () use ($project, $report, $service, $choice): void {
            $row = $project->services()->where('name', $service)->first();

            if ($choice->web) {
                $port = $choice->port ?? $row->port ?? $report->declaredPort($service)
                    ?? throw new DockyardException('Could not determine the port of `:service`. Give one.', ['service' => $service]);

                $project->pointDomainAt($service, $port, ServiceSource::User);
            }

            $project->services()->updateOrCreate(['name' => $service], [
                'host' => $choice->host,
                'port' => $choice->web ? $project->webService?->port : $choice->port,
                'is_vite' => $choice->vite,
                'source' => ServiceSource::User,
            ]);
        });
    }

    /**
     * Forget what the user chose for $service, so the compose file decides
     * again (remember() writes its settings next). A web service the user
     * chose gives the domain back to the service the compose file points
     * at; a service no longer in the compose file is forgotten. A compose
     * file that is missing or not valid names no service to give the
     * domain to, so the web service is kept as it is. A service the user
     * stopped by hand stays marked: that is not a setting.
     */
    public function reset(Project $project, ComposeReport $report, DetectedStack $stack, string $service): void
    {
        $project->getConnection()->transaction(function () use ($project, $report, $stack, $service): void {
            $row = $project->services()->where('name', $service)->first();

            if ($row === null) {
                return;
            }

            if (! $row->is_web) {
                $this->forgetSettings($row);

                return;
            }

            if (! $report->isValid()) {
                return;
            }

            $upstream = Upstream::resolve($report, $stack, null, null, null);
            $row->update(['source' => $upstream->source, 'host' => null, 'is_vite' => false]);
            $project->pointDomainAt($upstream->service, $upstream->port, $upstream->source);

            if ($upstream->service !== $service) {
                $this->forgetSettings($row);
            }
        });
    }

    /**
     * Delete the row of a service, or only what the user chose in it while
     * it says that they stopped the service by hand: then remember() fills
     * it in again, or deletes it once the compose file has no such service.
     */
    private function forgetSettings(ProjectService $row): void
    {
        if (! $row->stopped_by_user) {
            $row->delete();

            return;
        }

        $row->update(['host' => null, 'port' => null, 'is_vite' => false, 'published_ports' => null, 'source' => ServiceSource::Detected]);
    }

    /**
     * The project, other than $except, one of whose services takes $alias
     * on the shared network, as their settings say: `<slug>-<host>` for
     * each subdomain and `<slug>-<service>` for each Vite server.
     */
    public function aliasOwner(string $alias, ?Project $except = null): ?Project
    {
        $query = Project::query()->with('services');

        if ($except?->exists) {
            $query->whereKeyNot($except->getKey());
        }

        return $query->get()->first(fn (Project $project): bool => isset($this->aliases($project)[$alias]));
    }

    /**
     * The aliases the services of $project take on the shared network, as
     * their settings say, under $slug (its own one when not given).
     *
     * @return array<string, string> the service by alias
     */
    public function aliases(Project $project, ?string $slug = null): array
    {
        $slug ??= $project->slug;
        $aliases = [];

        foreach ($project->services as $service) {
            if ($service->host !== null && ! $service->is_web) {
                $aliases[NetworkAlias::of($slug, $service->host)] = $service->name;
            }

            if ($service->is_vite) {
                $aliases[NetworkAlias::of($slug, $service->name)] = $service->name;
            }
        }

        return $aliases;
    }

    /**
     * The aliases the services of $report take on the shared network under
     * $slug: one per subdomain and one per Vite server. $report must come
     * from configure().
     *
     * @return array<string, string> the service by alias
     */
    public function reportAliases(string $slug, ComposeReport $report): array
    {
        $report->assertConfigured();
        $aliases = [];

        foreach ($report->routes as $host => $route) {
            $aliases[NetworkAlias::of($slug, (string) $host)] = $route['service'];
        }

        foreach ($report->viteServices as $service) {
            $aliases[NetworkAlias::of($slug, $service)] = $service;
        }

        return $aliases;
    }

    /**
     * Refuse $aliases when another project, a service of another project or
     * an add-on already holds one of them on the shared network. $except is
     * the project the aliases belong to.
     *
     * @param  array<string, string>  $aliases  the service by alias
     *
     * @throws DockyardException when an alias is another project, a network alias of one of its services or an add-on
     */
    public function assertAliasesAvailable(array $aliases, ?Project $except = null): void
    {
        foreach ($aliases as $alias => $service) {
            $alias = (string) $alias;
            $owner = Project::findBySlug($alias);

            if ($owner !== null && $except?->exists && $owner->is($except)) {
                $owner = null;
            }

            $owner ??= $this->aliasOwner($alias, except: $except);

            if ($owner !== null) {
                throw new DockyardException('`:service` would join the shared network as [:alias], which the project [:project] already uses.', ['service' => $service, 'alias' => $alias, 'project' => $owner->slug]);
            }

            if (Addon::findByName($alias) !== null) {
                throw new DockyardException('`:service` would join the shared network as [:alias], which an add-on already uses.', ['service' => $service, 'alias' => $alias]);
            }
        }
    }

    /**
     * Whether the compose file decides the service's settings: not when the
     * user chose them, nor for the web service, which link() resolves.
     */
    private function isComposeOwned(ProjectService $service): bool
    {
        return ! $service->is_web && $service->source !== ServiceSource::User;
    }

    private function isChosen(?ProjectService $row): bool
    {
        return $row?->source === ServiceSource::User;
    }

    /**
     * The subdomains the user chose for services the compose file has.
     *
     * @param  Collection<string, ProjectService>  $rows
     * @return array{routes: array<string, Route>, warnings: list<Message>}
     */
    private function chosenRoutes(Collection $rows, ComposeReport $report): array
    {
        $routes = [];
        $warnings = [];

        foreach ($rows as $name => $row) {
            $summary = $report->services[$name] ?? null;

            if (! $this->isChosen($row) || $row->is_web || $row->host === null || $summary === null || isset($routes[$row->host])) {
                continue;
            }

            if ($summary['network_mode'] !== null) {
                $warnings[] = ComposeReport::isolated((string) $name, $summary['network_mode']);

                continue;
            }

            $port = $row->port ?? $report->declaredPort((string) $name);

            if ($port === null) {
                $warnings[] = new Message('Could not determine the port of `:service`. Give one in its settings.', ['service' => $name]);

                continue;
            }

            $routes[$row->host] = ['service' => (string) $name, 'port' => $port];
        }

        return ['routes' => $routes, 'warnings' => $warnings];
    }

    /**
     * Warnings about services the settings name that the compose file no
     * longer has, and about a web service that cannot be reached.
     *
     * @param  Collection<string, ProjectService>  $rows
     * @return list<Message>
     */
    private function missingServiceWarnings(Collection $rows, ComposeReport $report): array
    {
        $warnings = [];

        foreach ($rows as $name => $row) {
            $summary = $report->services[$name] ?? null;

            if ($row->is_web && $summary === null) {
                $warnings[] = new Message('The web service `:service` is no longer in the compose file, so the domain reaches nothing. Choose another one.', ['service' => $name]);
            } elseif ($row->is_web && $summary['network_mode'] !== null) {
                $warnings[] = ComposeReport::isolated((string) $name, $summary['network_mode']);
            } elseif ($this->isChosen($row) && $summary === null) {
                $warnings[] = new Message('You configured `:service`, but the compose file no longer has it. Its settings are kept in case it comes back.', ['service' => $name]);
            }
        }

        return $warnings;
    }

    /**
     * The subdomain $service is routed at, if any.
     */
    private function routedHost(ComposeReport $report, string $service): ?string
    {
        foreach ($report->routes as $host => $route) {
            if ($route['service'] === $service) {
                return (string) $host;
            }
        }

        return null;
    }

    private function cleanHost(?string $host): ?string
    {
        $host = strtolower(trim((string) $host));

        return $host === '' ? null : $host;
    }

    /**
     * @throws DockyardException when $host is not a DNS label or another service uses it
     */
    private function assertHostAvailable(ComposeReport $report, string $service, string $host): void
    {
        if (! Slug::isValid($host)) {
            throw new DockyardException('The subdomain must be a single DNS label (letters, digits and hyphens), e.g. `admin`.');
        }

        $other = $report->routes[$host]['service'] ?? null;

        if ($other !== null && $other !== $service) {
            throw new DockyardException('`:other` already uses the subdomain :host.', ['other' => $other, 'host' => $host]);
        }
    }

    /**
     * The subdomain the service is routed at, its port (the routed one, or
     * the one ComposeReport::declaredPort() picks) and whether it is a Vite
     * server, with where they come from.
     *
     * @param  ServiceSummary  $summary
     * @return array{host: ?string, port: ?int, is_vite: bool, source: ServiceSource}
     */
    private function settings(ComposeReport $report, string $name, array $summary): array
    {
        $host = null;
        $port = $report->declaredPort($name);

        foreach ($report->labelRoutes as $label => $route) {
            if ($route['service'] === $name) {
                $host = (string) $label;
                $port = $route['port'];
            }
        }

        $labelled = $summary['label_service']
            || $summary['label_port'] !== null
            || $summary['label_host'] !== null
            || $summary['label_vite'];

        return [
            'host' => $host,
            'port' => $port,
            'is_vite' => $summary['label_vite'],
            'source' => $labelled ? ServiceSource::Label : ServiceSource::Detected,
        ];
    }
}
