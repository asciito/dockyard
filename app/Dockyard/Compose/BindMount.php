<?php

namespace App\Dockyard\Compose;

/**
 * A folder of this Mac mounted into a service's container.
 */
final readonly class BindMount
{
    /**
     * @param  string  $source  absolute folder on this Mac, without a trailing slash
     * @param  string  $target  where the container sees it
     */
    public function __construct(
        public string $source,
        public string $target,
    ) {}

    /**
     * Whether $path (absolute, without a trailing slash) is the mounted
     * folder or one inside it.
     */
    public function contains(string $path): bool
    {
        return $path === $this->source || str_starts_with($path, $this->source.'/');
    }

    /**
     * Where the container sees $path, a folder this mount contains.
     */
    public function containerPath(string $path): string
    {
        $relative = substr($path, strlen($this->source));

        return (rtrim($this->target, '/').$relative) ?: '/';
    }
}
