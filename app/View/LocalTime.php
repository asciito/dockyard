<?php

namespace App\View;

use App\Dockyard\Host\Host;
use Carbon\CarbonInterface;

/**
 * Dates and times as the user reads them: in the computer's time zone and
 * with the format of the interface's language («4 dic. 2026», *Dec 4,
 * 2026*). The app keeps every time in UTC; only what is shown changes.
 */
class LocalTime
{
    public function __construct(private readonly Host $host) {}

    /**
     * The day: «4 dic. 2026», *Dec 4, 2026*.
     */
    public function date(CarbonInterface $time): string
    {
        $format = app()->getLocale() === 'en' ? 'MMM D, YYYY' : 'D MMM YYYY';

        return $this->local($time)->isoFormat($format);
    }

    /**
     * The time of day, to the second: «10:42:07».
     */
    public function time(CarbonInterface $time): string
    {
        return $this->local($time)->format('H:i:s');
    }

    private function local(CarbonInterface $time): CarbonInterface
    {
        return $time->copy()->setTimezone($this->host->timezone());
    }
}
