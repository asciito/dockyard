<?php

namespace App\Dockyard\Sharing;

use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Compose\NetworkAlias;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Projects\ProjectCompose;
use App\Dockyard\Projects\ProjectPublisher;
use App\Dockyard\Projects\ProjectServices;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\ProgressWriter;
use App\Dockyard\Support\ServiceChoice;
use App\Models\Project;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Shares a running project on the internet at one public address: a gateway
 * (ShareGateway) in front of the router and Vite, and a tunnel (Tunnel) to
 * it. The state file of the share says where, and the lock the tunnel holds
 * whether it is still open.
 *
 * @phpstan-import-type ServiceRow from ServiceChoice
 */
final class ProjectSharing
{
    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly ProjectServices $services,
        private readonly ProjectPublisher $publisher,
        private readonly ComposeOverride $override,
        private readonly Router $router,
        private readonly Docker $docker,
        private readonly ShareGateway $gateway,
        private readonly GatewayConfig $config,
        private readonly Tunnel $tunnel,
        private readonly NgrokToken $ngrokToken,
        private readonly CustomTunnel $customTunnel,
        private readonly Paths $paths,
    ) {}

    /**
     * The services of the project a browser reaches, the web one first.
     *
     * @return list<ShareableService>
     */
    public function shareable(Project $project): array
    {
        $services = array_map(
            fn (array $row) => new ShareableService($row['name'], $row['is_web'], $row['is_vite'], $row['host']),
            $this->reachable($project, $this->compose->inspect($project)),
        );

        usort($services, fn (ShareableService $a, ShareableService $b) => $b->web <=> $a->web);

        return $services;
    }

    /**
     * What to share unless the user says otherwise: every service, with only
     * the first Vite server, since one address has room for one.
     *
     * @return list<string>
     */
    public function suggested(Project $project): array
    {
        $names = [];
        $hasVite = false;

        foreach ($this->shareable($project) as $service) {
            $isVite = $service->vite && ! $service->web;

            if (! $isVite || ! $hasVite) {
                $names[] = $service->name;
            }

            $hasVite = $hasVite || $isVite;
        }

        return $names;
    }

    /**
     * Refuse to share $services of the project through $provider, without
     * asking Docker or starting anything, and return them with the web one,
     * which is always shared.
     *
     * @param  list<string>  $services
     * @return list<ShareableService>
     *
     * @throws DockyardException when a service cannot be shared, or the provider is not installed, lacks its authtoken or has settings that are not valid
     */
    public function assertCanShare(Project $project, ShareProvider $provider, array $services): array
    {
        $shareable = $this->shareable($project);
        $unknown = array_diff($services, array_map(fn (ShareableService $service) => $service->name, $shareable));

        if ($unknown !== []) {
            throw new DockyardException('[:service] cannot be shared: only the web service, Vite and the services with a subdomain are reached by a browser.', ['service' => implode(', ', $unknown)]);
        }

        if (! ($shareable[0]->web ?? false)) {
            throw new DockyardException(':name has no web service to share.', ['name' => $project->name]);
        }

        $chosen = array_values(array_filter($shareable, fn (ShareableService $service) => $service->web || in_array($service->name, $services, true)));

        if (count(array_filter($chosen, fn (ShareableService $service) => $service->vite && ! $service->web)) > 1) {
            throw new DockyardException('Only one Vite server fits in one address. Share one of them.');
        }

        if (! $this->tunnel->isInstalled($provider)) {
            throw new DockyardException(':provider is not installed. Choose it in the Share step of the assistant: Settings → Environment → Open the assistant.', ['provider' => $provider->label()]);
        }

        $this->customTunnel->settings($project->slug, $provider);

        if ($provider->needsToken() && ! $this->hasNgrokToken($project->slug)) {
            throw new DockyardException('ngrok needs the authtoken of your account. Save it with `dockyard share login` or in the Share dialog.');
        }

        return $chosen;
    }

    /**
     * Share $services of the project through $provider. An earlier share of
     * the project ends first. When a step fails, nothing stays shared.
     *
     * @param  list<string>  $services  the web service is shared anyway
     *
     * @throws DockyardException
     */
    public function share(string $slug, ShareProvider $provider, array $services, ?callable $output = null): Share
    {
        $project = Project::findBySlugOrFail($slug);
        $chosen = $this->assertCanShare($project, $provider, $services);
        $this->docker->ensureAvailable();

        if (! in_array($project->composeProjectName(), $this->docker->runningComposeProjects(), true)) {
            throw new DockyardException(':name is not running. Start it before you share it.', ['name' => $project->name]);
        }

        $progress = ProgressWriter::to($output);

        $this->router->ensureRunning($output);
        $this->stop($slug, $output);

        $hosts = array_values(array_filter(array_map(fn (ShareableService $service) => $service->web ? null : $service->host, $chosen)));

        try {
            $progress->line('Starting the gateway…');
            $port = $this->gateway->start($slug, $this->gatewayConfig($project, $chosen, $hosts), $output);

            $progress->line("Opening the tunnel with {$provider->label()}…");
            $url = $this->tunnel->open($provider, $slug, $port, $provider->needsToken() ? $this->ngrokToken->read() : null);
        } catch (Throwable $e) {
            rescue(fn () => $this->stop($slug));

            throw $e;
        }

        $share = new Share($slug, $provider, $url, array_map(fn (ShareableService $service) => $service->name, $chosen), $hosts);
        JsonFile::write($this->paths->shareState($slug), $share->toArray());

        return $share;
    }

    /**
     * Stop sharing the project $slug. The tunnel ends first, so from then on
     * nobody reaches it, whatever happens to the gateway: while Docker does
     * not answer its files stay, for the next call to remove it.
     */
    public function stop(string $slug, ?callable $output = null): void
    {
        $this->tunnel->close($slug);
        @unlink($this->paths->shareState($slug));

        if ($this->gateway->stop($slug, $output)) {
            File::deleteDirectory($this->paths->share($slug));
            @unlink($this->paths->shareLock($slug));
        } else {
            // It holds the authtoken.
            @unlink($this->paths->shareTunnel($slug));
        }
    }

    /**
     * Close the tunnel share() was opening, when it is interrupted: the
     * tunnel does not end with the process that started it. It does not wait
     * for Docker: the gateway, which only this Mac reaches, is removed by the
     * next stop().
     */
    public function abandon(string $slug): void
    {
        $this->tunnel->close($slug);
        @unlink($this->paths->shareState($slug));
        // It holds the authtoken.
        @unlink($this->paths->shareTunnel($slug));
    }

    /**
     * How the project $slug is shared now, or null. It only reads two small
     * files.
     */
    public function current(string $slug): ?Share
    {
        $file = $this->paths->shareState($slug);

        return is_file($file) && $this->tunnel->isOpen($slug)
            ? Share::fromArray($slug, JsonFile::read($file))
            : null;
    }

    /**
     * The slugs with something of a share left, open or not: what stopping
     * everything has to end.
     *
     * @return list<string>
     */
    public function slugs(): array
    {
        $slugs = array_map(
            fn (string $file) => substr(basename($file, '.json'), strlen('_share.')),
            glob($this->paths->shareStateFiles()) ?: [],
        );

        return array_values(array_unique([...$slugs, ...array_map(basename(...), glob($this->paths->share('*'), GLOB_ONLYDIR) ?: [])]));
    }

    /**
     * The providers whose program is on this Mac, the ones to choose from.
     *
     * @return list<ShareProvider>
     */
    public function installed(): array
    {
        return array_values(array_filter(ShareProvider::cases(), $this->tunnel->isInstalled(...)));
    }

    /**
     * Whether ngrok can share the project $slug: with the authtoken of its own
     * settings, or the general one.
     */
    public function hasNgrokToken(string $slug): bool
    {
        return $this->customTunnel->ngrokToken($slug) !== null || $this->ngrokToken->read() !== null;
    }

    /**
     * The Homebrew formulae of the $providers that are not on this Mac.
     *
     * @param  list<ShareProvider>  $providers
     * @return list<string>
     */
    public function missingPrograms(array $providers): array
    {
        return array_values(array_map(
            fn (ShareProvider $provider) => $provider->program(),
            array_filter($providers, fn (ShareProvider $provider) => ! $this->tunnel->isInstalled($provider)),
        ));
    }

    /**
     * The services a browser reaches: the web one, those with a subdomain
     * and the Vite servers. One that Vite and the web share is only the web.
     *
     * @return list<ServiceRow>
     */
    private function reachable(Project $project, ComposeReport $report): array
    {
        return array_values(array_filter(
            $this->services->list($project, $report),
            fn (array $row) => $row['in_compose'] && $row['network_mode'] === null && ($row['is_web'] || $row['host'] !== null || $row['is_vite']),
        ));
    }

    /**
     * @param  list<ShareableService>  $chosen
     * @param  list<string>  $hosts
     */
    private function gatewayConfig(Project $project, array $chosen, array $hosts): string
    {
        $vite = array_find($chosen, fn (ShareableService $service) => $service->vite && ! $service->web);

        return $this->config->render(
            caddy: $this->router->caddyContainer(),
            siteUrl: $this->router->siteUrl($project->domain(), $this->publisher->isSecured($project)),
            hosts: $hosts,
            socketHost: $this->socketHost($chosen),
            vite: $vite === null ? null : $this->viteServer($project, $vite),
            livewire: $this->usesLivewire($project),
        );
    }

    /**
     * The subdomain that serves WebSockets, known by its name or its
     * service's: Echo asks for it by host, not by address, so the gateway
     * has to know which one it is.
     *
     * @param  list<ShareableService>  $chosen
     */
    private function socketHost(array $chosen): ?string
    {
        return array_find(
            $chosen,
            fn (ShareableService $service) => ! $service->web && $service->host !== null
                && preg_match('/reverb|soketi|pusher|socket|\bws\b/i', "{$service->name} {$service->host}") === 1,
        )?->host;
    }

    /**
     * How the gateway reaches the Vite server, and every address the pages
     * may have for it: the one Laravel's plugin leaves in `public/hot`, and
     * the port it publishes on this Mac.
     *
     * @throws DockyardException when no port of it is known
     */
    private function viteServer(Project $project, ShareableService $service): ViteServer
    {
        $report = $this->compose->inspect($project);
        $row = array_find($this->reachable($project, $report), fn (array $row) => $row['name'] === $service->name);
        $alias = NetworkAlias::of($project->slug, $service->name);
        $laravel = $this->compose->isLaravel($project);
        $hot = $laravel ? $this->hotAddress($project) : null;
        $published = [];
        $port = $row['port'] ?? null;

        foreach ($this->override->viteForwards($report, $project->slug) as $forward) {
            [$on, $to, $target] = explode(':', $forward);

            if ($to === $alias) {
                $published[] = $on;
                $port = (int) $target;
            }
        }

        if ($port === null) {
            throw new DockyardException('Dockyard does not know the port of the Vite server [:service]. Set it in its settings.', ['service' => $service->name]);
        }

        $scheme = $hot['scheme'] ?? ($laravel && $this->publisher->isSecured($project) ? 'https' : 'http');
        $domain = $project->domain();
        $authorities = $hot === null ? [] : [$hot['authority']];

        foreach (array_unique([...$published, (string) $port]) as $number) {
            array_push($authorities, "{$domain}:{$number}", "{$service->name}.{$domain}:{$number}", "localhost:{$number}", "127.0.0.1:{$number}");
        }

        return new ViteServer("{$scheme}://{$alias}:{$port}", array_values(array_unique($authorities)), $laravel ? 'resources' : 'src');
    }

    /**
     * The address Laravel's Vite plugin leaves for the pages while the dev
     * server runs, or null.
     *
     * @return array{scheme: string, authority: string}|null
     */
    private function hotAddress(Project $project): ?array
    {
        $hot = rescue(fn () => trim((string) OptionalFile::read("{$project->path}/public/hot")), '', report: false);

        // It goes into the configuration of nginx, and the project wrote it.
        return preg_match('#^(https?)://([A-Za-z0-9.-]+(?::\d+)?)/?\z#', $hot, $match) === 1
            ? ['scheme' => $match[1], 'authority' => $match[2]]
            : null;
    }

    private function usesLivewire(Project $project): bool
    {
        foreach (['composer.lock', 'composer.json'] as $file) {
            try {
                if (str_contains((string) OptionalFile::read("{$project->path}/{$file}"), '"livewire/livewire"')) {
                    return true;
                }
            } catch (RuntimeException) {
                continue;
            }
        }

        return false;
    }
}
