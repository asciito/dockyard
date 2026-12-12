<?php

namespace App\Dockyard\Support;

/**
 * Where the configuration of a project's service comes from. Each one wins
 * over the next: what the user chose in the app, the
 * `dockyard.*` labels in the compose file, and what Dockyard detected.
 */
enum ServiceSource: string
{
    case User = 'user';
    case Label = 'label';
    case Detected = 'detected';
}
