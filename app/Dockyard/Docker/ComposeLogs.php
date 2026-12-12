<?php

namespace App\Dockyard\Docker;

/**
 * The output of `docker compose logs --timestamps` in time order. Compose
 * reads every container at once and writes what arrives first, so each read
 * puts the containers in another order and pads their names to another
 * width, and a log read again and again (a live one) would jump around.
 */
class ComposeLogs
{
    /**
     * A line of a container: its name, a bar and the time in UTC, which
     * Docker always writes with nine decimals, so it sorts as text.
     */
    private const TIMESTAMPED_LINE = '/^(\S+)\s+\| ((\d{4}-\d{2}-\d{2}T[\d:.]+Z).*)$/s';

    /**
     * $log with the lines of its containers sorted by their time and their
     * bars lined up after the longest name, and the lines without a time
     * (errors of Compose) at the end, as they came.
     */
    public static function inTimeOrder(string $log): string
    {
        $timed = [];
        $untimed = [];

        foreach (explode("\n", $log) as $line) {
            if (preg_match(self::TIMESTAMPED_LINE, $line, $match) === 1) {
                $timed[] = ['container' => $match[1], 'text' => $match[2], 'time' => $match[3]];
            } else {
                $untimed[] = $line;
            }
        }

        usort($timed, fn (array $a, array $b): int => $a['time'] <=> $b['time']);

        $width = max([0, ...array_map(fn (array $line): int => strlen($line['container']), $timed)]);
        $lines = array_map(fn (array $line): string => str_pad($line['container'], $width).'  | '.$line['text'], $timed);

        return implode("\n", [...$lines, ...$untimed]);
    }
}
