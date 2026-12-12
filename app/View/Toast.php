<?php

namespace App\View;

use InvalidArgumentException;

/**
 * A temporary notice about something the user just did, shown by the
 * <dock:toast> region (docs/diseno/componentes.md#toast).
 *
 * Success, warning and info notices go away after five seconds; a danger
 * notice stays until it is closed, because it says what to do next.
 */
final readonly class Toast
{
    /**
     * The browser event the <dock:toast> region listens to.
     */
    public const EVENT = 'dock-toast';

    public const VARIANTS = ['success', 'warning', 'danger', 'info'];

    private const DEFAULT_DURATION = 5000;

    public int $duration;

    public function __construct(
        public string $text,
        public string $variant = 'success',
        public ?string $heading = null,
        ?int $duration = null,
    ) {
        if (! in_array($variant, self::VARIANTS, true)) {
            throw new InvalidArgumentException("Unknown toast variant [{$variant}]. Use success, warning, danger or info.");
        }

        if ($duration !== null && $duration < 0) {
            throw new InvalidArgumentException('A toast duration is a number of milliseconds, or 0 to keep it until it is closed.');
        }

        $this->duration = $duration ?? ($variant === 'danger' ? 0 : self::DEFAULT_DURATION);
    }

    /**
     * What the region receives with the event.
     *
     * @return array{variant: string, heading: ?string, text: string, duration: int}
     */
    public function payload(): array
    {
        return [
            'variant' => $this->variant,
            'heading' => $this->heading,
            'text' => $this->text,
            'duration' => $this->duration,
        ];
    }
}
