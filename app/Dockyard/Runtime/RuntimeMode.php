<?php

namespace App\Dockyard\Runtime;

/**
 * Whose Docker Dockyard uses, saved in config.json
 * (`runtime`). Nothing changes it on its own: only creating or deleting
 * the Dockyard machine does.
 */
enum RuntimeMode: string
{
    /** The user's Docker (Docker Desktop, OrbStack, their Colima…): used, never managed. */
    case External = 'external';

    /** Dockyard's own Colima machine, the `dockyard` profile. */
    case Managed = 'managed';

    public const DEFAULT = self::External;
}
