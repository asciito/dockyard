<?php

namespace App\Dockyard\Support;

/**
 * A cause of failure Dockyard recognises in what a command printed, so the
 * interface can say what to do instead of showing that output, which stays
 * in the log of the operation.
 */
enum KnownCause
{
    /**
     * A download that could not reach its server: no internet connection,
     * no name resolution, or a server that did not answer. Failures to reach
     * Docker itself (its socket) or a port on this Mac are not this.
     */
    case Offline;

    /**
     * What each cause looks like in the output of docker, Go programs and curl.
     */
    private const SIGNATURES = [
        'Offline' => [
            '/\bno such host\b/i',
            '/temporary failure in name resolution/i',
            '/\bserver misbehaving\b/i',
            '/network is unreachable/i',
            '/no route to host/i',
            '/dial tcp [^\n]*i\/o timeout/i',
            '/tls handshake timeout/i',
            '/request canceled while waiting for connection/i',
            '/client\.timeout exceeded while awaiting headers/i',
            '/could not resolve host/i',
        ],
    ];

    /**
     * The cause $output shows, or null when Dockyard does not recognise one.
     */
    public static function in(string $output): ?self
    {
        foreach (self::cases() as $cause) {
            foreach (self::SIGNATURES[$cause->name] as $signature) {
                if (preg_match($signature, $output) === 1) {
                    return $cause;
                }
            }
        }

        return null;
    }

    /**
     * What the user can do about it.
     */
    public function advice(): Message
    {
        return match ($this) {
            self::Offline => new Message('There is no internet connection, or the server did not answer. Check your connection and try again.'),
        };
    }
}
