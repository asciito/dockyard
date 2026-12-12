<?php

namespace App\Dockyard\Support;

/**
 * What a reload of the router did with a new configuration.
 */
enum CaddyReload: string
{
    /** Caddy loaded it (or restarted with it, when the local CA changed). */
    case Reloaded = 'reloaded';

    /** Nothing changed, so Caddy was not asked to reload. */
    case Unchanged = 'unchanged';

    /** The files are written; Caddy loads them when the router starts. */
    case RouterStopped = 'router-stopped';

    /** Caddy refused it and keeps serving the previous one; the reason is in Warnings. */
    case Rejected = 'rejected';
}
