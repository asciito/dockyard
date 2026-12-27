<?php

namespace App\Dockyard\Router;

use App\Dockyard\Support\DisplayName;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Models\Project;

/**
 * Generates the Caddyfile and one site file per project. Caddy imports
 * every file in sites/, so registering a project is just writing a file.
 */
class CaddyConfig
{
    /**
     * Hosts the catch-all answers on HTTPS. Caddy only signs on-demand
     * certificates for these: any other name (`google.com`) gets no
     * certificate from the local CA. Two levels cover a
     * project's subdomains, `vite.shop.localhost`.
     */
    private const ON_DEMAND_HOSTS = 'https://localhost, https://*.localhost, https://*.*.localhost';

    public function __construct(private readonly Paths $paths) {}

    /**
     * Once the local CA exists, Caddy signs on-demand certificates with it, so
     * every *.localhost host answers on 443 too. Browsers that upgrade
     * *.localhost to HTTPS (Chromium does) would otherwise hit a closed port. The root also
     * acts as the intermediate, and storage lives in a folder named after the
     * CA fingerprint: Caddy would otherwise keep serving intermediates and leaf
     * certificates from its data volume that an older root signed.
     */
    public function main(): string
    {
        $ca = $this->hasCa();
        $storage = $this->caStorage() ?? '';

        $pki = $ca ? <<<PKI
	storage file_system /data/{$storage}
	skip_install_trust
	pki {
		ca local {
			name "Dockyard Local CA"
			root {
				cert /certs/ca/rootCA.pem
				key /certs/ca/rootCA-key.pem
			}
			intermediate {
				cert /certs/ca/rootCA.pem
				key /certs/ca/rootCA-key.pem
			}
		}
	}

PKI : '';

        $catchAll = $ca ? 'http://, '.self::ON_DEMAND_HOSTS." {\n".$this->onDemandTls() : "http:// {\n";

        return <<<CADDY
# Managed by Dockyard. Changes are overwritten.
{
	admin localhost:2019
	auto_https disable_redirects
{$pki}}

import /etc/caddy/sites/*.caddy

# Any host without a site of its own.
{$catchAll}	error "No project is registered for this host" 404

{$this->errorPage('not-registered.html')}
}

CADDY;
    }

    /**
     * @param  string|null  $upstream  host:port reachable on the shared network
     * @param  array<string, array{service: string, upstream: string}>  $routes  extra subdomains keyed by host label
     * @param  bool|null  $custom  whether the site imports the user's directives; null: when their applied copy exists
     */
    public function site(Project $project, ?string $upstream, bool $secured, array $routes = [], ?bool $custom = null): string
    {
        $domain = $project->domain();
        $name = self::sanitize($project->name);
        $path = str_replace(["\n", "\r"], ' ', $project->path);

        $custom ??= is_file($this->paths->appliedSite($project->slug));
        $import = $custom ? $this->customImport($project->slug) : null;
        $sites = [['hosts' => [$domain, "*.{$domain}"], 'handler' => $this->proxy($name, $upstream, $import)]];

        // An exact host wins over the *.<domain> wildcard, and the wildcard
        // certificate already covers every route.
        foreach ($routes as $host => $route) {
            $routeName = $name.' · '.self::sanitize($host);
            $sites[] = ['hosts' => ["{$host}.{$domain}"], 'handler' => $this->proxy($routeName, $route['upstream'], $import)];
        }

        $header = "# Managed by Dockyard. Project: {$name}\n# Path: {$path}\n";

        // Without the redirect, the site still answers HTTPS with an on-demand
        // certificate so browsers that force HTTPS do not hit a closed port.
        if (! $secured) {
            return $header.$this->unforcedBlocks($sites);
        }

        $tls = "\ttls /certs/{$project->slug}.pem /certs/{$project->slug}-key.pem\n";
        // 308, not 301: an app that ignores the proxy's headers writes its forms
        // with http://, and a browser drops what a form sends on a 301.
        $redirect = $this->block([$domain, "*.{$domain}"], ['http'], "\tredir https://{host}{uri} 308");

        return $header.$redirect."\n".$this->blocks($sites, ['https'], $tls);
    }

    /**
     * A plain proxy for a web UI that is not a registered project (an add-on's
     * console). Like projects without forced HTTPS, it answers on both
     * schemes, with on-demand certificates once the local CA exists.
     */
    private function proxySite(string $name, string $domain, string $upstream): string
    {
        $name = self::sanitize($name);
        $site = ['hosts' => [$domain], 'handler' => $this->proxy($name, $upstream)];

        return "# Managed by Dockyard. Add-on: {$name}\n".$this->unforcedBlocks([$site]);
    }

    /**
     * Write proxySite() as the site file $site. Returns whether the file
     * changed, so the caller only reloads Caddy when it has to.
     */
    public function writeProxy(string $site, string $name, string $domain, string $upstream): bool
    {
        return $this->put($site, $this->proxySite($name, $domain, $upstream));
    }

    /**
     * The folder of Caddy's data volume that keeps the certificates the
     * current local CA signs, named after its fingerprint, or null without
     * a CA.
     */
    public function caStorage(): ?string
    {
        if (! $this->hasCa()) {
            return null;
        }

        return 'ca-'.substr(strtolower((string) sha1_file($this->paths->caCertificate())), 0, 12);
    }

    /**
     * Whether the local CA exists, certificate and key: until then the sites
     * cannot get on-demand certificates.
     */
    public function hasCa(): bool
    {
        return is_file($this->paths->caCertificate()) && is_file($this->paths->caKey());
    }

    /**
     * Strip what could break a value written between double quotes, or in a
     * comment: nothing left can close the quote, start a placeholder or begin
     * a new line. It does not add the quotes.
     */
    public static function sanitize(string $value): string
    {
        return str_replace(['"', '`', '{', '}'], '', DisplayName::clean($value));
    }

    /**
     * Write the project's site file. Returns whether the file changed, so
     * the caller only reloads Caddy when it has to.
     *
     * @param  array<string, array{service: string, upstream: string}>  $routes  extra subdomains (see ComposeReport::routeUpstreams())
     */
    public function write(Project $project, ?string $upstream, bool $secured, array $routes = []): bool
    {
        return $this->put($project->slug, $this->site($project, $upstream, $secured, $routes));
    }

    /**
     * Delete the project's site file and the applied copy of its custom
     * directives. Caddy notices on its next reload.
     */
    public function remove(string $slug): void
    {
        @unlink($this->paths->site($slug));
        @unlink($this->paths->appliedSite($slug));
    }

    /**
     * The project's site file as Dockyard wrote it, or null.
     */
    public function read(string $slug): ?string
    {
        $file = $this->paths->site($slug);

        return OptionalFile::read($file);
    }

    /**
     * Remove site files that no longer belong to a project or add-on.
     *
     * Returns whether a file was removed, so the caller only reloads Caddy
     * when it has to.
     *
     * @param  list<string>  $sites  site names to keep: project slugs and add-on sites
     */
    public function pruneExcept(array $sites): bool
    {
        $removed = false;

        foreach ([...(glob($this->paths->siteFiles()) ?: []), ...(glob($this->paths->appliedSiteFiles()) ?: [])] as $file) {
            if (! in_array(basename($file, '.caddy'), $sites, true)) {
                @unlink($file);
                $removed = true;
            }
        }

        return $removed;
    }

    /**
     * The blocks of a site without forced HTTPS: plain HTTP and, once the
     * local CA exists, HTTPS with on-demand certificates.
     *
     * @param  list<array{hosts: list<string>, handler: string}>  $sites
     */
    private function unforcedBlocks(array $sites): string
    {
        if (! $this->hasCa()) {
            return $this->blocks($sites, ['http'], '');
        }

        return $this->blocks($sites, ['http', 'https'], $this->onDemandTls());
    }

    /**
     * One block per site, each answering on every scheme, with the same
     * TLS directive before its handler.
     *
     * @param  list<array{hosts: list<string>, handler: string}>  $sites
     * @param  list<string>  $schemes
     */
    private function blocks(array $sites, array $schemes, string $tls): string
    {
        $blocks = array_map(fn (array $site) => $this->block($site['hosts'], $schemes, $tls.$site['handler']), $sites);

        return implode("\n", $blocks);
    }

    /**
     * @param  list<string>  $hosts
     * @param  list<string>  $schemes
     */
    private function block(array $hosts, array $schemes, string $body): string
    {
        $addresses = [];

        foreach ($schemes as $scheme) {
            foreach ($hosts as $host) {
                $addresses[] = "{$scheme}://{$host}";
            }
        }

        return implode(', ', $addresses)." {\n{$body}\n}\n";
    }

    /**
     * @param  string|null  $import  the user's directives, imported before the proxy
     */
    private function proxy(string $name, ?string $upstream, ?string $import = null): string
    {
        return "\tvars dockyard_project \"{$name}\"\n"
            .($import !== null ? "\timport {$import}\n" : '')
            .($upstream !== null
                ? "\tvars dockyard_upstream \"{$upstream}\"\n\treverse_proxy {$upstream} {\n\t\tlb_try_duration 5s\n\t}\n"
                : "\terror \"No upstream is configured\" 502\n")
            ."\n".$this->errorPage('error.html');
    }

    private function onDemandTls(): string
    {
        return "\ttls internal {\n\t\ton_demand\n\t}\n";
    }

    /**
     * Errors raised by Caddy itself (unknown host, upstream down) render one of
     * the HTML templates in router/errors. Responses produced by the app,
     * including its own 4xx/5xx pages, are proxied untouched and never get here.
     * The X-Dockyard-Error header lets the probe tell both apart.
     */
    private function errorPage(string $template): string
    {
        return "\thandle_errors {\n\t\theader X-Dockyard-Error {err.status_code}\n\t\troot * /etc/caddy/errors\n\t\trewrite * /{$template}\n\t\ttemplates\n\t\tfile_server\n\t}";
    }

    private function put(string $site, string $contents): bool
    {
        $file = $this->paths->site($site);

        if (OptionalFile::read($file) === $contents) {
            return false;
        }

        $this->paths->ensure();
        PrivateFile::replace($file, $contents);

        return true;
    }

    /**
     * Where Caddy reads the applied copy of the user's directives (CustomSite).
     */
    private function customImport(string $slug): string
    {
        return "/etc/caddy/sites/custom/{$slug}.caddy";
    }
}
