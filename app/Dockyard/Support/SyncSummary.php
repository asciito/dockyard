<?php

namespace App\Dockyard\Support;

use App\Dockyard\Locale;

/**
 * What syncing the router covered: the sites written for the registered
 * projects and add-ons, the language of its error pages and what Caddy
 * did with the result.
 */
final readonly class SyncSummary
{
    public function __construct(
        public int $projects,
        public int $addons,
        public Locale $errorPagesLocale,
        public CaddyReload $reload,
    ) {}
}
