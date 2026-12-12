<?php

namespace App\Dockyard\Runtime;

/**
 * Whether the Dockyard machine exists and runs, as Colima says.
 */
enum MachineState: string
{
    case Running = 'running';
    case Stopped = 'stopped';

    /** Colima has no `dockyard` machine: never created, or deleted outside Dockyard. */
    case Missing = 'missing';

    /** Colima could not be asked: it is not installed, or it failed. */
    case Unknown = 'unknown';
}
