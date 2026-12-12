<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Support\Bytes;

/**
 * What Colima says about the Dockyard machine: its state and, when it
 * exists, the resources it has now (memory and disk in GB). They can differ
 * from the ones saved in config.json until it starts again with those.
 */
final readonly class MachineStatus
{
    public function __construct(
        public MachineState $state,
        public ?Resources $resources = null,
        public ?string $arch = null,
    ) {}

    /**
     * The machine from a line of `colima list --json`.
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromColima(array $row): self
    {
        $state = strtolower((string) ($row['status'] ?? '')) === 'running' ? MachineState::Running : MachineState::Stopped;

        return new self(
            state: $state,
            resources: new Resources(
                cpus: (int) ($row['cpus'] ?? 0),
                memory: (int) round(((int) ($row['memory'] ?? 0)) / Bytes::PER_GB),
                disk: (int) round(((int) ($row['disk'] ?? 0)) / Bytes::PER_GB),
            ),
            arch: isset($row['arch']) ? (string) $row['arch'] : null,
        );
    }

    public function exists(): bool
    {
        return $this->state === MachineState::Running || $this->state === MachineState::Stopped;
    }
}
