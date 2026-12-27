<?php

namespace App\Dockyard\Support;

/**
 * Whether a Compose project (a project or an add-on) runs, from its
 * containers. Its word and colours live in the design system's state map
 * (App\View\Components\Dock\State), not here.
 */
enum RunState: string
{
    /** Every container runs. */
    case Running = 'running';

    /** Some containers run and others do not, or one keeps restarting. */
    case Partial = 'partial';

    /** Every container is stopped, or there are none. */
    case Stopped = 'stopped';

    /** Docker does not answer, so nobody knows. */
    case Unknown = 'unknown';

    public function isRunning(): bool
    {
        return $this === self::Running;
    }

    public function isStopped(): bool
    {
        return $this === self::Stopped;
    }
}
