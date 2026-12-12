<?php

namespace App\View;

use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;

/**
 * Caddy's log as a person reads it (patrones.md#logs-de-los-contenedores).
 * Caddy writes one JSON object per event; each becomes
 * `[time] LEVEL  logger  message  field=value …`, with the time in the
 * computer's time zone. A line that is not one of those objects, such as
 * a notice of the container, stays as it is.
 */
class CaddyLog
{
    /** The fields the line shows in its own columns. */
    private const COLUMNS = ['ts', 'level', 'logger', 'msg'];

    /** Fields that identify the error for Caddy's developers, not for the user. */
    private const HIDDEN = ['err_id', 'err_trace'];

    /** How wide the level column is: the longest of DEBUG, INFO, WARN and ERROR. */
    private const LEVEL_WIDTH = 5;

    public function __construct(private readonly LocalTime $time) {}

    public function format(string $log): string
    {
        return implode("\n", array_map($this->line(...), explode("\n", $log)));
    }

    private function line(string $line): string
    {
        $event = json_decode($line, true);

        if (! is_array($event) || ! is_string($event['msg'] ?? null)) {
            return $line;
        }

        $time = $this->time($event['ts'] ?? null);
        $level = str_pad(strtoupper($this->scalar($event['level'] ?? '')), self::LEVEL_WIDTH);
        $text = array_filter(
            [$this->scalar($event['logger'] ?? ''), $event['msg'], $this->fields($event)],
            fn (string $part): bool => $part !== '',
        );

        return ($time === null ? '' : "[{$time}] ").$level.'  '.implode('  ', $text);
    }

    /**
     * The time of the event, from the Unix time Caddy writes by default or
     * from a date, or null when it has none.
     */
    private function time(mixed $timestamp): ?string
    {
        try {
            $time = match (true) {
                is_int($timestamp), is_float($timestamp) => Carbon::createFromTimestamp($timestamp, 'UTC'),
                is_string($timestamp) && $timestamp !== '' => Carbon::parse($timestamp),
                default => null,
            };
        } catch (InvalidFormatException) {
            return null;
        }

        return $time === null ? null : $this->time->time($time);
    }

    /**
     * The rest of the event, as `field=value` pairs.
     *
     * @param  array<array-key, mixed>  $event
     */
    private function fields(array $event): string
    {
        $fields = array_diff_key($event, array_flip([...self::COLUMNS, ...self::HIDDEN]));
        $pairs = [];

        foreach ($fields as $name => $value) {
            $pairs[] = $name.'='.$this->value((string) $name, $value);
        }

        return implode(' ', $pairs);
    }

    private function value(string $name, mixed $value): string
    {
        if ($name === 'request' && is_array($value) && isset($value['method'])) {
            $value = trim($this->scalar($value['method']).' '.$this->scalar($value['host'] ?? '').$this->scalar($value['uri'] ?? ''));
        }

        if (is_array($value)) {
            return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $text = $this->scalar($value);

        return $text === '' || preg_match('/[\s"]/', $text) === 1 ? '"'.addcslashes($text, '"\\').'"' : $text;
    }

    private function scalar(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }
}
