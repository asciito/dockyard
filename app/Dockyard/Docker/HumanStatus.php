<?php

namespace App\Dockyard\Docker;

/**
 * The status of a container as people read it. Docker reports uptimes in
 * seconds ("Up 12 seconds"), which ticks like a clock on every refresh.
 */
class HumanStatus
{
    /**
     * $status with anything under a minute read as "less than a minute".
     */
    public static function of(string $status): string
    {
        $seconds = '(?:Less than a second|About a second|\d+ seconds?)';

        return (string) preg_replace(
            ["/^Up {$seconds}/i", "/^(Exited \\(-?\\d+\\)|Created|Restarting \\(-?\\d+\\)) {$seconds} ago/i"],
            ['Up less than a minute', '$1 less than a minute ago'],
            $status,
        );
    }
}
