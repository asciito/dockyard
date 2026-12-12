<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\ConnectionDetails;
use App\Dockyard\Support\LocalDomain;
use App\Models\Addon;

/**
 * How to reach an add-on: from other containers on the shared network, from
 * the Mac, from a database client, or its web UI through the router.
 */
final class AddonConnection
{
    public function __construct(
        private readonly Router $router,
        private readonly CaddyConfig $caddy,
    ) {}

    /**
     * How to connect from other containers on the shared network: the
     * add-on's name and its container port.
     */
    public function connection(Addon $addon): ConnectionDetails
    {
        return $this->connectionTo($addon, $addon->name, $addon->type->ports()[$addon->type->mainRole()]);
    }

    /**
     * How to connect from the Mac itself: the port published on 127.0.0.1.
     */
    public function connectionFromMac(Addon $addon): ConnectionDetails
    {
        return $this->connectionTo($addon, '127.0.0.1', $addon->mainPort());
    }

    /**
     * Connection URL for $client, from the Mac (127.0.0.1 and the published
     * port), or null when $client does not open add-ons of this type. The
     * URL is the type's (AddonType::url()) with the client's scheme.
     * TablePlus also takes the name shown, the color of its status bar and
     * a tag.
     */
    public function clientUrl(Addon $addon, DatabaseClient $client): ?string
    {
        $scheme = $client->scheme($addon->type);

        if ($scheme === null) {
            return null;
        }

        $url = $addon->type->url($addon, '127.0.0.1', $addon->mainPort(), $scheme);

        if ($url === null || $client !== DatabaseClient::TablePlus) {
            return $url;
        }

        $options = http_build_query([
            'name' => "{$addon->name} (Dockyard)",
            'statusColor' => strtoupper(ltrim($addon->type->color(), '#')),
            'env' => 'local',
        ], encoding_type: PHP_QUERY_RFC3986);

        return "{$url}?{$options}";
    }

    /**
     * The add-on's web console (RustFS, Mailpit), served by the router at
     * `<name>.localhost`, or null when its type has none.
     */
    public function webUrl(Addon $addon): ?string
    {
        if ($addon->type->webPort() === null) {
            return null;
        }

        $url = $this->router->siteUrl(LocalDomain::for($addon->name), secured: $this->caddy->hasCa());

        return $url.$addon->type->webPath();
    }

    private function connectionTo(Addon $addon, string $host, int $port): ConnectionDetails
    {
        return new ConnectionDetails(
            host: $host,
            port: $port,
            url: $addon->type->url($addon, $host, $port),
            variables: $addon->type->dotenv($addon, $host, $port),
        );
    }
}
