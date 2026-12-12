<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\BinaryFinder;

/**
 * Where colima is: the configured binary (config dockyard.machine.colima_binary)
 * or the first one in the search paths. The Dockyard machine and a Colima
 * of the user's run the same binary.
 */
final class ColimaBinary
{
    /**
     * @param  list<string>  $searchPaths
     */
    public function __construct(
        private readonly ?string $configured,
        private readonly array $searchPaths,
    ) {}

    /**
     * @throws DockyardException when Colima is not installed
     */
    public function path(): string
    {
        if ($this->configured) {
            return $this->configured;
        }

        return BinaryFinder::find('colima', $this->searchPaths)
            ?? throw new DockyardException('Colima is not installed. Install it with Homebrew: brew install colima.');
    }
}
