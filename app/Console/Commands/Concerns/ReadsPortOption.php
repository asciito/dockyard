<?php

namespace App\Console\Commands\Concerns;

use App\Dockyard\Exceptions\DockyardException;

/**
 * For commands with a --port option, a container port, or other options
 * that carry ports.
 */
trait ReadsPortOption
{
    /**
     * The --port option as a number, checked before anything is asked;
     * anything but digits is refused instead of being cut short (`80abc`).
     *
     * @throws DockyardException when it is not a port
     */
    protected function portOption(): ?int
    {
        $port = $this->option('port');

        return $port === null ? null : $this->portNumber((string) $port);
    }

    /**
     * $port, given in an option, as a number; anything but digits is
     * refused instead of being cut short (`80abc`).
     *
     * @throws DockyardException when it is not a port
     */
    protected function portNumber(string $port): int
    {
        if (! ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new DockyardException('The port must be between 1 and 65535.');
        }

        return (int) $port;
    }
}
