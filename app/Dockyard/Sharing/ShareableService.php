<?php

namespace App\Dockyard\Sharing;

/**
 * A service of a project that a browser reaches, so it can be shared: the
 * web service, a Vite dev server or one with its own subdomain. The others
 * (a database, Redis, a queue) are reached by these inside Docker.
 */
final readonly class ShareableService
{
    /**
     * @param  string|null  $host  its extra subdomain (`admin` for `admin.shop.localhost`)
     */
    public function __construct(
        public string $name,
        public bool $web,
        public bool $vite,
        public ?string $host,
    ) {}
}
