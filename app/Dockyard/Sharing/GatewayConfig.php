<?php

namespace App\Dockyard\Sharing;

/**
 * Writes the nginx configuration of the gateway of a shared project, which
 * makes everything the browser needs fit in one public address:
 *
 *   - the site, and each shared subdomain under PREFIX, go to Caddy with
 *     the local domain, so the app and the user's directives see the same
 *     request as on this Mac;
 *   - what Vite serves (its client, the sources, the hot reload socket) goes
 *     to its dev server. Only those paths: Vite would hand out any file of
 *     the project;
 *   - the local addresses in the answers become the public one. Caddy cannot
 *     rewrite a body, which is why this is nginx.
 *
 * What it answers is compressed: here it is no longer as the project sent it,
 * and the tunnel is the slow part of the way. A browser that comes back only
 * downloads what changed.
 *
 * The public address is read from each request, so the gateway can run before
 * the tunnel gives one.
 */
final class GatewayConfig
{
    /** Where the shared subdomains are: `/_dockyard/admin/` for `admin.shop.localhost`. */
    public const PREFIX = '/_dockyard/';

    /** What the gateway itself answers, to know that it is up. */
    public const HEALTH = '/_dockyard-share';

    /** The port nginx listens on inside its container. */
    public const PORT = 8080;

    /** What is worth compressing besides HTML, which nginx always does. No streams: compressing would hold them back. */
    private const COMPRESSED = 'text/css text/javascript application/javascript application/json application/manifest+json application/wasm application/xml image/svg+xml';

    /** Attributes and functions whose root-relative addresses move under PREFIX with their subdomain. */
    private const ROOT_RELATIVE = ['href="', "href='", 'src="', "src='", 'action="', "action='", 'url(', 'url("', "url('"];

    /**
     * @param  string  $caddy  the name of the router's container
     * @param  string  $siteUrl  the address of the site on this Mac, with its port when it is not the default
     * @param  list<string>  $hosts  the shared subdomains
     * @param  string|null  $socketHost  the one of $hosts that serves WebSockets (Reverb, soketi)
     * @param  bool  $livewire  whether the pages carry Livewire snapshots, which break when an address in them changes
     */
    public function render(string $caddy, string $siteUrl, array $hosts = [], ?string $socketHost = null, ?ViteServer $vite = null, bool $livewire = false): string
    {
        [$scheme, $authority] = explode('://', $siteUrl, 2);
        $domain = strtok($authority, ':');
        $router = $scheme === 'https' ? "https://{$caddy}:443" : "http://{$caddy}:80";

        $targets = ['site' => ['upstream' => $router, 'authority' => $authority, 'site' => $siteUrl]];

        foreach ($hosts as $host) {
            $targets["host-{$host}"] = ['upstream' => $router, 'authority' => "{$host}.{$authority}", 'site' => "{$scheme}://{$host}.{$authority}"];
        }

        if ($vite !== null) {
            $targets['vite'] = ['upstream' => $vite->upstream, 'authority' => $vite->authorities[0], 'site' => $siteUrl];
        }

        // Where each local address ends in the public one.
        $moves = array_fill_keys([$authority, $domain, ...($vite->authorities ?? [])], '');

        foreach ($hosts as $host) {
            $moves["{$host}.{$authority}"] = $moves["{$host}.{$domain}"] = self::PREFIX.$host;
        }

        uksort($moves, fn (string $a, string $b) => strlen($b) <=> strlen($a) ?: strcmp($a, $b));

        $filters = [
            ...$this->viteClientFilters($vite),
            ...$this->socketFilters($socketHost, $domain),
            ...$this->addressFilters($moves, $livewire),
        ];

        $redirects = [];

        foreach ($moves as $local => $path) {
            $redirects[] = "proxy_redirect https://{$local} https://\$http_host{$path};";
            $redirects[] = "proxy_redirect http://{$local} https://\$http_host{$path};";
        }

        $maps = $this->maps($targets, $hosts, $socketHost, $vite).$this->versionMaps([...$hosts, ...$filters]);
        $server = self::indent([...$redirects, ...$filters], 4);
        $locations = implode("\n", array_map(fn (string $host) => $this->hostLocation($host, $redirects, $filters), $hosts));
        $port = self::PORT;
        $health = self::HEALTH;
        $compressed = self::COMPRESSED;

        return <<<NGINX
# Managed by Dockyard. Changes are overwritten.
map_hash_bucket_size 256;
{$maps}
server {
    listen {$port};
    server_tokens off;
    absolute_redirect off;
    resolver 127.0.0.11 valid=10s;
    client_max_body_size 0;
    large_client_header_buffers 4 32k;

    proxy_http_version 1.1;
    proxy_ssl_server_name on;
    proxy_ssl_name \$share_name;
    proxy_read_timeout 1h;
    proxy_buffer_size 32k;
    proxy_buffers 8 32k;
    proxy_busy_buffers_size 64k;
    proxy_set_header Host \$share_authority;
    proxy_set_header Accept-Encoding "";
    proxy_set_header Upgrade \$http_upgrade;
    proxy_set_header Connection \$share_connection;
    proxy_set_header Origin \$share_origin;
    proxy_set_header Referer \$share_referer;
    proxy_set_header If-None-Match \$share_none_match;
    proxy_set_header If-Modified-Since "";
    proxy_cookie_domain {$domain} \$host;
    # Preloads of local addresses: sub_filter only reaches the body.
    proxy_hide_header Link;
    proxy_hide_header ETag;
    proxy_hide_header Last-Modified;
    add_header X-Robots-Tag "noindex, nofollow" always;
    add_header ETag \$share_etag;

    gzip on;
    gzip_comp_level 6;
    gzip_min_length 1024;
    gzip_proxied any;
    gzip_vary on;
    gzip_types {$compressed};

    # Without it sub_filter drops the ETag.
    sub_filter_last_modified on;
    sub_filter_once off;
    sub_filter_types text/css text/javascript application/javascript application/json application/manifest+json;
{$server}

    location = {$health} {
        access_log off;
        return 204;
    }

    # Vite reads files outside the project through it.
    location ^~ /@fs/ {
        return 403;
    }

{$locations}
    location / {
        proxy_pass \$share_upstream;
    }
}

NGINX;
    }

    /**
     * The maps that choose where each request goes, from what it asks for and
     * the page it comes from. The words of $share_key are all chosen here:
     * nothing a request carries is copied to it, so no request can make up a
     * key that opens Vite to other paths.
     *
     * @param  array<string, array{upstream: string, authority: string, site: string}>  $targets
     * @param  list<string>  $hosts
     */
    private function maps(array $targets, array $hosts, ?string $socketHost, ?ViteServer $vite): string
    {
        $prefixes = $referers = $paths = $rules = [];

        foreach ($hosts as $host) {
            $path = self::PREFIX.$host;
            $prefixes[] = "\"~^{$path}/\" host-{$host};";
            $referers[] = "\"~^https?://[^/]+{$path}/\" host-{$host};";
            $rules[] = "\"~^host-{$host}:\" host-{$host};";
        }

        if ($vite !== null) {
            $served = "/(@|node_modules/|{$vite->sources}/|__vite|__laravel_vite)";
            $referers[] = "\"~^https?://[^/]+{$served}\" vite;";
            // Vite would give the source of a PHP file; $uri has its dots resolved.
            $paths = ['"~\.php$" app;', "\"~^{$served}\" vite;", '"~^/vendor/" vendor;'];
            $rules[] = '"~:hot:socket$" vite;';
        }

        if ($socketHost !== null) {
            $paths[] = '"~^/app/[^/]+$" pusher;';
            $rules[] = "\"~^site:[^:]*:pusher:[^:]*:[^:]*:socket$\" host-{$socketHost};";
        }

        $rules[] = '"~:page:[^:]*:[^:]*$" site;';

        foreach ($hosts as $host) {
            $rules[] = "\"~^site:host-{$host}:\" host-{$host};";
        }

        if ($vite !== null) {
            $rules[] = '"~^site:[^:]*:vite:" vite;';
            $rules[] = '"~^site:vite:vendor:" vite;';
        }

        $blocks = [
            self::map('$http_upgrade', '$share_connection', ['default upgrade;', "'' '';"]),
            self::map('$http_upgrade', '$share_socket', ['default request;', '"~*^websocket$" socket;']),
            self::map('$http_sec_websocket_protocol', '$share_hot', ['default cold;', 'vite-hmr hot;', 'vite-ping hot;']),
            self::map('$http_sec_fetch_mode', '$share_mode', ['default asset;', 'navigate page;']),
            self::map('$request_uri', '$share_prefix', ['default site;', ...$prefixes]),
            self::map('$http_referer', '$share_from', ['default site;', ...$referers]),
            self::map('$uri', '$share_path', ['default app;', ...$paths]),
            self::map('"$share_prefix:$share_from:$share_path:$share_mode:$share_hot:$share_socket"', '$share_target', ['default site;', ...$rules]),
        ];

        $values = [
            '$share_upstream' => fn (array $target) => $target['upstream'],
            '$share_authority' => fn (array $target) => $target['authority'],
            '$share_name' => fn (array $target) => strtok($target['authority'], ':'),
            '$share_site' => fn (array $target) => $target['site'],
        ];

        foreach ($values as $variable => $value) {
            $lines = [];

            foreach ($targets as $name => $target) {
                $lines[] = "{$name} \"{$value($target)}\";";
            }

            $blocks[] = self::map('$share_target', $variable, $lines);
        }

        // Only the public address becomes the local one: another site's stays, for the app to refuse it.
        $blocks[] = self::map('"$http_origin|$http_host"', '$share_origin', [
            'default $http_origin;',
            '"~^https?://(?<share_o>[^|]+)\|\k<share_o>$" $share_site;',
        ]);
        $blocks[] = self::map('"$http_referer|$http_host"', '$share_referer', [
            'default $http_referer;',
            '"~^https?://(?<share_r>[^/|]+)(?:'.self::PREFIX.'[^/|]+)?(?<share_rp>/[^|]*)?\|\k<share_r>$" "$share_site$share_rp";',
        ]);

        return implode('', $blocks);
    }

    /**
     * The ETag of a file says which version the project sent, not what the
     * gateway changed in it. A mark of those changes goes in front, so a
     * browser does not keep a file with the addresses of an earlier share.
     *
     * @param  list<string>  $changes
     */
    private function versionMaps(array $changes): string
    {
        $mark = hash('xxh32', implode("\n", $changes));

        return self::map('$upstream_http_etag', '$share_etag', [
            "default '';",
            "\"~^(?:W/)?\\\"(?<share_e>[^\\\"]+)\\\"$\" \"W/\\\"{$mark}-\$share_e\\\"\";",
        ]).self::map('$http_if_none_match', '$share_none_match', [
            "default '';",
            "\"~^(?:W/)?\\\"{$mark}-(?<share_n>[^\\\"]+)\\\"$\" \"W/\\\"\$share_n\\\"\";",
        ]);
    }

    /**
     * The hot reload client of Vite connects to the address it was
     * configured with: without it, it uses the one of the page.
     *
     * @return list<string>
     */
    private function viteClientFilters(?ViteServer $vite): array
    {
        if ($vite === null) {
            return [];
        }

        $filters = [self::filter('"ws" || (importMetaUrl', '"wss" || (importMetaUrl')];

        foreach ($vite->authorities as $authority) {
            [$name, $port] = [...explode(':', $authority, 2), null];
            $filters[] = self::filter("\"{$name}\" || importMetaUrl", 'importMetaUrl');

            if ($port !== null) {
                $filters[] = self::filter("const hmrPort = {$port};", 'const hmrPort = null;');
            }
        }

        return array_values(array_unique($filters));
    }

    /**
     * Echo gets the host of the WebSocket server on its own, without a
     * scheme: it connects to the public address, whose sockets reach it.
     *
     * @return list<string>
     */
    private function socketFilters(?string $host, string $domain): array
    {
        if ($host === null) {
            return [];
        }

        return [
            self::filter("\"{$host}.{$domain}\"", '"$host"'),
            self::filter("'{$host}.{$domain}'", "'\$host'"),
        ];
    }

    /**
     * Turn each local address into the public one, as it is and as JSON
     * writes it (`https:\/\/`). A Livewire snapshot is JSON inside an
     * attribute, signed: there the ones after `&quot;` stay as they are.
     *
     * @param  array<string, string>  $moves  path in the public address, by local address, the longest first
     * @return list<string>
     */
    private function addressFilters(array $moves, bool $livewire): array
    {
        $filters = [];
        $before = $livewire ? ['"', "'", '>', '('] : [''];

        foreach ($moves as $local => $path) {
            foreach (['https' => 'https', 'http' => 'https', 'wss' => 'wss', 'ws' => 'wss'] as $scheme => $public) {
                $filters[] = self::filter("{$scheme}://{$local}", "{$public}://\$http_host{$path}");
                $escaped = str_replace('/', '\/', $path);

                foreach ($before as $character) {
                    $filters[] = self::filter("{$character}{$scheme}:\/\/{$local}", "{$character}{$public}:\/\/\$http_host{$escaped}");
                }
            }
        }

        return $filters;
    }

    /**
     * The shared subdomain $host under PREFIX. Its pages do not know they
     * moved, so their root-relative addresses get the prefix too.
     *
     * @param  list<string>  $redirects
     * @param  list<string>  $filters
     */
    private function hostLocation(string $host, array $redirects, array $filters): string
    {
        $path = self::PREFIX.$host;
        $relative = [];

        foreach (self::ROOT_RELATIVE as $opening) {
            // `//cdn.example.com` is another site, not a path: it is matched first and left as it is.
            $relative[] = self::filter("{$opening}//", "{$opening}//");
            $relative[] = self::filter("{$opening}/", "{$opening}{$path}/");
        }

        $body = self::indent([
            "rewrite ^{$path}(/.*)$ $1 break;",
            'proxy_pass $share_upstream;',
            ...$redirects,
            "proxy_redirect / {$path}/;",
            ...$filters,
            ...$relative,
        ], 8);

        return <<<NGINX
    location = {$path} {
        return 302 {$path}/;
    }

    location ^~ {$path}/ {
{$body}
    }

NGINX;
    }

    private static function filter(string $local, string $public): string
    {
        return 'sub_filter '.self::quote($local).' '.self::quote($public).';';
    }

    /**
     * A string of nginx's configuration. A backslash it does not know is
     * kept by nginx as it is, so only the quotes are escaped.
     */
    private static function quote(string $value): string
    {
        return '"'.str_replace('"', '\"', $value).'"';
    }

    /**
     * @param  list<string>  $lines
     */
    private static function map(string $source, string $variable, array $lines): string
    {
        return "\nmap {$source} {$variable} {\n".self::indent($lines, 4)."\n}\n";
    }

    /**
     * @param  list<string>  $lines
     */
    private static function indent(array $lines, int $spaces): string
    {
        return implode("\n", array_map(fn (string $line) => str_repeat(' ', $spaces).$line, $lines));
    }
}
