<?php

namespace App\Dockyard\Support;

/**
 * How an app reaches an add-on from one place (other containers on the
 * shared network, or the Mac): its host and port, its connection URL and
 * the variables a Laravel app puts in its `.env`. AddonConnection makes it;
 * the add-on's panel shows it.
 */
final readonly class ConnectionDetails
{
    /**
     * @param  string|null  $url  the connection URL with its credentials; null for add-ons whose clients take none
     * @param  array<string, string>  $variables  the `.env` variables, by name
     */
    public function __construct(
        public string $host,
        public int $port,
        public ?string $url,
        public array $variables,
    ) {}

    /**
     * The variables as the lines of a `.env` file.
     */
    public function dotenv(): string
    {
        return collect($this->variables)
            ->map(fn (string $value, string $name) => "{$name}={$value}")
            ->implode("\n");
    }
}
