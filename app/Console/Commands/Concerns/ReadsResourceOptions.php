<?php

namespace App\Console\Commands\Concerns;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\Resources;

/**
 * For commands with the --cpus, --memory and --disk options of the Dockyard
 * machine. Whether the values fit this Mac is checked by Resources, the one
 * rule for the assistant, Settings and the commands.
 */
trait ReadsResourceOptions
{
    /**
     * The resources given as options, each one falling back to $fallback.
     *
     * @throws DockyardException when an option is not a whole number
     */
    protected function resourceOptions(Resources $fallback): Resources
    {
        return new Resources(
            cpus: $this->wholeNumberOption('cpus') ?? $fallback->cpus,
            memory: $this->wholeNumberOption('memory') ?? $fallback->memory,
            disk: $this->wholeNumberOption('disk') ?? $fallback->disk,
        );
    }

    /**
     * Whether any of the three options was given.
     */
    protected function hasResourceOptions(): bool
    {
        return $this->option('cpus') !== null || $this->option('memory') !== null || $this->option('disk') !== null;
    }

    /**
     * @throws DockyardException
     */
    private function wholeNumberOption(string $option): ?int
    {
        $value = $this->option($option);

        if ($value === null) {
            return null;
        }

        if (! ctype_digit((string) $value)) {
            throw new DockyardException('--:option must be a whole number.', ['option' => $option]);
        }

        return (int) $value;
    }
}
