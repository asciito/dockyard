<?php

namespace App\View\Components\Dock;

use App\Dockyard\Support\RunState;
use InvalidArgumentException;

/**
 * The state map of the design system (docs/diseno/fundamentos.md#mapa-de-estados):
 * the one place that decides the word and the colours of a project, add-on or
 * router state. `status` and `state-dot` read it; no view does.
 */
enum State: string
{
    case Running = 'running';
    case Partial = 'partial';
    case Stopped = 'stopped';
    case Unknown = 'unknown';
    case Failed = 'failed';

    /** An operation is running: it wins over the state. */
    case Busy = 'busy';

    /**
     * The state named $state, or the one of a project or add-on that runs as
     * $state says.
     */
    public static function fromName(string|RunState $state): self
    {
        if ($state instanceof RunState) {
            return self::from($state->value);
        }

        return self::tryFrom($state) ?? throw new InvalidArgumentException(
            "Unknown state [{$state}]. Use running, partial, stopped, unknown, failed or busy."
        );
    }

    public function word(): string
    {
        return match ($this) {
            self::Running => __('Running'),
            self::Partial => __('Partially running'),
            self::Stopped => __('Stopped'),
            self::Unknown => __('Docker unavailable'),
            self::Failed => __('Failed'),
            self::Busy => __('Working'),
        };
    }

    /**
     * The tone of its badge.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Running => 'success',
            self::Partial => 'warning',
            self::Stopped, self::Unknown => 'neutral',
            self::Failed => 'danger',
            self::Busy => 'accent',
        };
    }

    /**
     * The background of its dot: the mark of its tone, except while busy,
     * which has a token of its own.
     */
    public function mark(): string
    {
        if ($this === self::Busy) {
            return 'bg-busy';
        }

        return Tone::from($this->tone())->markClass();
    }
}
