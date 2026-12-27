<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Addons\Addons;
use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Compose\BindMount;
use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Compose\CustomOverride;
use App\Dockyard\Compose\NodeServices;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Router\Router;
use App\Dockyard\Settings;
use App\Dockyard\Support\HostUser;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Dockyard\Support\SyncSummary;
use App\Models\Addon;
use App\Models\Project;

/**
 * The files Dockyard derives from a registered project: its Caddy site,
 * its Compose override and the shell profile its containers mount.
 */
final class ProjectPublisher
{
    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly ProjectServices $services,
        private readonly ComposeOverride $override,
        private readonly CustomOverride $custom,
        private readonly CaddyConfig $caddy,
        private readonly Router $router,
        private readonly Certificates $certificates,
        private readonly Addons $addons,
        private readonly Settings $settings,
        private readonly Paths $paths,
    ) {}

    /**
     * Save the services of its compose file, rewrite the project's site and
     * override, and reload Caddy when the site changed. A certificate issued
     * again keeps its file names, so the site stays the same: with
     * $certificateIssued, Caddy is reloaded anyway, or it would keep serving
     * the old one.
     */
    public function publish(Project $project, ?ComposeReport $report = null, bool $certificateIssued = false): void
    {
        $report ??= $this->compose->inspect($project);
        $this->services->remember($project, $report);
        $report = $this->services->configure($project, $report);
        $siteChanged = $this->writeSite($project, $report);
        $this->writeOverride($project, $report);
        $this->router->reloadQuietly(sitesChanged: $siteChanged || $certificateIssued);
    }

    /**
     * Save the services of every project, rewrite every site file (e.g. after
     * the published ports changed) and the router's own files, and reload
     * Caddy when one of them changed.
     */
    public function sync(): SyncSummary
    {
        $projects = Project::allByName();
        $sitesChanged = [];

        foreach ($projects as $project) {
            $report = $this->compose->inspect($project, fresh: true);
            $this->services->remember($project, $report);
            $sitesChanged[] = $this->writeSite($project, $this->services->configure($project, $report));
        }

        $sitesChanged[] = $this->addons->sync();

        $addonSites = $this->addons->all()->map(fn (Addon $addon) => $addon->site())->values()->all();
        $sitesChanged[] = $this->caddy->pruneExcept([...$projects->pluck('slug')->all(), ...$addonSites]);

        // Writes the router's files too, and reloads when the Caddyfile changed.
        $reload = $this->router->reloadQuietly(sitesChanged: in_array(true, $sitesChanged, true));

        return new SyncSummary(
            projects: $projects->count(),
            addons: count($addonSites),
            errorPagesLocale: $this->router->errorPagesLocale(),
            reload: $reload,
        );
    }

    /**
     * Write the project's Caddy site: its domain, the upstream it proxies to
     * (none when the service is gone from the compose file) and its extra
     * subdomains. Caddy is not reloaded here. Returns whether the file
     * changed.
     *
     * A compose file that cannot be read right now (an edit saved halfway)
     * says nothing about the upstream, so an existing site is left as it
     * is: rewriting it would take the project offline until the next fix.
     */
    public function writeSite(Project $project, ComposeReport $report): bool
    {
        if (! $this->canDescribeSite($report) && $this->caddy->read($project->slug) !== null) {
            return false;
        }

        // HTTPS is only enabled in Caddy once the certificate exists; a site
        // pointing at a missing certificate would make the whole config invalid.
        return $this->caddy->write($project, $this->upstream($project, $report), $this->isSecured($project), $report->routeUpstreams($project->slug));
    }

    /**
     * The project's site as writeSite() would write it once the user's
     * directives are applied, so they can be validated before Caddy can
     * load them.
     */
    public function siteWithDirectives(Project $project, ComposeReport $report): string
    {
        return $this->caddy->site($project, $this->upstream($project, $report), $this->isSecured($project), $report->routeUpstreams($project->slug), custom: true);
    }

    /**
     * Whether the compose file was read and nothing blocks it, so the site
     * can be derived from it.
     */
    public function canDescribeSite(ComposeReport $report): bool
    {
        return $report->isValid();
    }

    /**
     * Whether the site is served over HTTPS: the project wants it and its
     * certificate was issued.
     */
    public function isSecured(Project $project): bool
    {
        return $project->https && $this->certificates->exists($project->slug);
    }

    /**
     * host:port of the web service on the shared network, or null when there
     * is none or it is gone from the compose file.
     */
    private function upstream(Project $project, ComposeReport $report): ?string
    {
        $web = $project->webService;

        if ($web?->port === null || ! isset($report->services[$web->name])) {
            return null;
        }

        return $report->upstreamHost($project->slug, $web->name).':'.$web->port;
    }

    private function writeOverride(Project $project, ComposeReport $report): void
    {
        if (! $this->canDescribeSite($report)) {
            return;
        }

        // Before render(): installShellProfile() writes into the Dockyard home.
        $this->paths->ensure();

        $override = $this->override->render(
            $report,
            alias: $project->slug,
            upstream: $project->webService?->name,
            reservedPorts: $this->settings->routerPorts(),
            tls: $this->tls($project),
            shell: $this->installShellProfile($project, $report),
            generated: $project->hasGeneratedCompose(),
            node: $this->nodeAsHost($project, $report),
        );

        PrivateFile::replace($this->paths->override($project->slug), $override);
    }

    /**
     * Write Dockyard's shell profile for a Laravel project and return it with
     * each service that mounts the project folder (the app, workers,
     * php-fpm…). Nothing is written for other projects.
     *
     * @return array{profile: string, services: list<string>}|null
     */
    private function installShellProfile(Project $project, ComposeReport $report): ?array
    {
        if (! $this->compose->isLaravel($project)) {
            return null;
        }

        $mountingServices = array_filter($report->serviceNames(), fn (string $name) => $this->mountsProjectFolder($project, $report, $name));
        $services = array_values($mountingServices);

        if ($services === []) {
            return null;
        }

        $profile = $this->paths->shellProfile();
        $contents = (string) file_get_contents(resource_path('shell/laravel.sh'));

        // Written in place: containers mount this single file, and replacing
        // it with a new one would leave them reading the old copy. It holds
        // no secrets, and the container's own user (www-data) must read it.
        if (OptionalFile::read($profile) !== $contents) {
            file_put_contents($profile, $contents);
        }

        if ((fileperms($profile) & 0777) !== 0644) {
            chmod($profile, 0644);
        }

        return ['profile' => $profile, 'services' => $services];
    }

    private function mountsProjectFolder(Project $project, ComposeReport $report, string $service): bool
    {
        return collect($report->bindMounts($service, $project->path))->contains(fn (BindMount $mount) => $mount->contains($project->path));
    }

    /**
     * The Node services of a generated compose file that run with the ids
     * of this Mac's user. A compose file of the user's is left as it is.
     *
     * @return array{ids: string, services: non-empty-array<string, array{image: string, command: list<string>|null}>}|null
     */
    private function nodeAsHost(Project $project, ComposeReport $report): ?array
    {
        $ids = HostUser::ids();

        if ($ids === null || ! $project->hasGeneratedCompose()) {
            return null;
        }

        $services = NodeServices::runnableAsHost($report, $this->custom->services($project->slug));

        return $services === [] ? null : ['ids' => $ids, 'services' => $services];
    }

    /**
     * The site's certificate, when it has HTTPS and it was issued.
     *
     * @return array{domain: string, cert: string, key: string}|null
     */
    private function tls(Project $project): ?array
    {
        if (! $this->isSecured($project)) {
            return null;
        }

        return ['domain' => $project->domain(), 'cert' => $this->paths->certificate($project->slug), 'key' => $this->paths->certificateKey($project->slug)];
    }
}
