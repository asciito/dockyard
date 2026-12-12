<?php

namespace App\Livewire\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Runtime\Resources;

/**
 * The resources of the Dockyard machine as the user types them, in the
 * setup assistant and in the container runtime card of Settings: their
 * range on this Mac, whether they are valid and the memory warning.
 */
trait EditsMachineResources
{
    /** The machine's resources, as typed. */
    public mixed $cpus = null;

    public mixed $memory = null;

    public mixed $disk = null;

    /**
     * The range of each resource on this Mac: the disk of a machine that
     * exists ($currentDisk) starts at what it has, and can stay above the
     * maximum.
     *
     * @return array{minimums: array{cpus: int, memory: int, disk: int}, maximums: array{cpus: int, memory: int, disk: int}}
     */
    protected function resourceRanges(Dockyard $dockyard, ?int $currentDisk = null): array
    {
        $minimums = $dockyard->resourceMinimums($currentDisk);
        $maximums = $dockyard->resourceLimits();

        return [
            'minimums' => ['cpus' => $minimums->cpus, 'memory' => $minimums->memory, 'disk' => $minimums->disk],
            'maximums' => ['cpus' => $maximums->cpus, 'memory' => $maximums->memory, 'disk' => max($maximums->disk, $currentDisk ?? 0)],
        ];
    }

    /**
     * The resources as typed, or null while one is not a whole number
     * (marked on its field unless $quietly).
     */
    protected function typedResources(bool $quietly = false): ?Resources
    {
        $values = [];

        foreach (['cpus', 'memory', 'disk'] as $field) {
            $value = filter_var($this->{$field}, FILTER_VALIDATE_INT);

            if ($value === false) {
                if (! $quietly) {
                    $this->addError($field, __('Write a whole number.'));
                }

                return null;
            }

            $values[] = $value;
        }

        return new Resources(...$values);
    }

    /**
     * The resources as typed, when each is a whole number within its range
     * on this Mac; otherwise null, with the fields marked.
     */
    protected function validResources(Dockyard $dockyard, ?int $currentDisk = null): ?Resources
    {
        $this->resetErrorBag();
        $resources = $this->typedResources();

        if ($resources === null) {
            return null;
        }

        foreach ($dockyard->resourceProblems($resources, $currentDisk) as $field => $problem) {
            $this->addError($field, $problem->localized());
        }

        return $this->getErrorBag()->isEmpty() ? $resources : null;
    }

    /**
     * Whether the memory typed is more than half of this Mac's ($macMemory, in GB).
     */
    protected function takesHalfTheMemory(?int $macMemory): bool
    {
        $memory = filter_var($this->memory, FILTER_VALIDATE_INT);

        return $memory !== false && $macMemory !== null && $memory * 2 > $macMemory;
    }
}
