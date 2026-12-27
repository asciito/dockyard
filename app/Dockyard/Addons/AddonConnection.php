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
     * add-on's name and its container port. With $login, to that database
     * and as that user instead of the add-on's own.
     */
    public function connection(Addon $addon, ?DatabaseLogin $login = null): ConnectionDetails
    {
        return $this->connectionTo($addon, $addon->name, $addon->type->ports()[$addon->type->mainRole()], $login);
    }

    /**
     * How to connect from the Mac itself: the port published on 127.0.0.1.
     * $login as in connection().
     */
    public function connectionFromMac(Addon $addon, ?DatabaseLogin $login = null): ConnectionDetails
    {
        return $this->connectionTo($addon, '127.0.0.1', $addon->mainPort(), $login);
    }

    /**
     * Connection URL for $client, from the Mac (127.0.0.1 and the published
     * port), or null when $client does not open add-ons of this type. The
     * URL is the type's (AddonType::url()) with the client's scheme.
     * TablePlus also takes the name shown, the color of its status bar and
     * a tag. $login as in connection(); its name shown tells it apart.
     */
    public function clientUrl(Addon $addon, DatabaseClient $client, ?DatabaseLogin $login = null): ?string
    {
        $scheme = $client->scheme($addon->type);

        if ($scheme === null) {
            return null;
        }

        $url = $addon->type->url($addon, '127.0.0.1', $addon->mainPort(), $scheme, $login);

        if ($url === null || $client !== DatabaseClient::TablePlus) {
            return $url;
        }

        $options = http_build_query([
            'name' => $login === null ? "{$addon->name} (Dockyard)" : "{$addon->name}/{$login->database} as {$login->username} (Dockyard)",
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

    private function connectionTo(Addon $addon, string $host, int $port, ?DatabaseLogin $login): ConnectionDetails
    {
        return new ConnectionDetails(
            host: $host,
            port: $port,
            url: $addon->type->url($addon, $host, $port, login: $login),
            variables: $addon->type->dotenv($addon, $host, $port, $login),
        );
    }
}
