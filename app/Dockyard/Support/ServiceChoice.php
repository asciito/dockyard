<?php

namespace App\Dockyard\Support;

/**
 * What the user chose for one service of a project, in the app or with
 * `dockyard service set`: whether the project's domain points at it, its
 * extra subdomain, the container port the router reaches and whether it
 * runs a Vite dev server. It wins over the compose file.
 *
 * A ServiceRow is a service as Dockyard routes it, whoever chose it
 * (ProjectServices::list()): `in_compose` is false for one the user
 * configured that the compose file no longer has.
 *
 * @phpstan-type ServiceRow array{name: string, is_web: bool, host: ?string, port: ?int, is_vite: bool, source: ServiceSource, in_compose: bool, network_mode: ?string}
 */
final readonly class ServiceChoice
{
    public function __construct(
        public bool $web,
        public ?string $host,
        public ?int $port,
        public bool $vite,
    ) {}
}
