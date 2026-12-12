<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Hardware;
use App\Dockyard\Support\Message;

/**
 * The CPUs, memory and disk of the Dockyard machine, memory and disk in
 * GB. The rules are written once here: the proposal for this Mac, the
 * minimums and the limits, used by the internal command, the setup
 * assistant and Settings.
 */
final readonly class Resources
{
    public const MINIMUM_CPUS = 2;

    public const MINIMUM_MEMORY = 2;

    public const MINIMUM_DISK = 20;

    /** Memory left to macOS: the machine never takes all of it. */
    public const MEMORY_KEPT_FOR_THE_SYSTEM = 2;

    private const PROPOSED_MEMORY = 4;

    private const PROPOSED_DISK = 100;

    public function __construct(
        public int $cpus,
        public int $memory,
        public int $disk,
    ) {}

    /**
     * What the machine gets unless the user chooses otherwise: half the
     * cores (2 at least), 4 GB of memory and 100 GB of disk, each cut down
     * to what this Mac allows.
     */
    public static function proposed(Hardware $hardware): self
    {
        $limits = self::limits($hardware);

        return new self(
            cpus: min(max(self::MINIMUM_CPUS, intdiv($limits->cpus, 2)), $limits->cpus),
            memory: min(self::PROPOSED_MEMORY, $limits->memory),
            disk: min(self::PROPOSED_DISK, $limits->disk),
        );
    }

    /**
     * Whether a Docker of the user's with $cpus and $memory (GB) gives its
     * containers too little: fewer than 2 CPUs or less than 4 GB. Colima's
     * own default, 2 GB, is short for a project with its database. It gets
     * a warning, never a refusal.
     */
    public static function fallsShort(int $cpus, int $memory): bool
    {
        return $cpus < self::MINIMUM_CPUS || $memory < self::PROPOSED_MEMORY;
    }

    /**
     * The most this Mac can give: its cores, its memory but 2 GB, and the
     * free space of the disk that holds the Dockyard home.
     */
    public static function limits(Hardware $hardware): self
    {
        return new self(
            cpus: $hardware->cores(),
            memory: $hardware->memory() - self::MEMORY_KEPT_FOR_THE_SYSTEM,
            disk: $hardware->freeDisk(),
        );
    }

    /**
     * Refuse a Mac that cannot give the machine its minimums (fewer than 2
     * cores or 4 GB of memory, or less than 20 GB free).
     *
     * @throws DockyardException
     */
    public static function assertEnough(Hardware $hardware): void
    {
        $limits = self::limits($hardware);

        if ($limits->cpus < self::MINIMUM_CPUS || $limits->memory < self::MINIMUM_MEMORY || $limits->disk < self::MINIMUM_DISK) {
            throw new DockyardException('This Mac cannot run the Dockyard machine: it needs at least :cpus cores, :memory GB of memory and :disk GB of free disk. Use your own Docker instead.', [
                'cpus' => self::MINIMUM_CPUS,
                'memory' => self::MINIMUM_MEMORY + self::MEMORY_KEPT_FOR_THE_SYSTEM,
                'disk' => self::MINIMUM_DISK,
            ]);
        }
    }

    /**
     * Refuse values below the minimums or above what this Mac allows. The
     * disk of a machine that exists ($currentDisk) only grows: Colima
     * cannot make it smaller.
     *
     * @throws DockyardException
     */
    public function assertFits(Hardware $hardware, ?int $currentDisk = null): void
    {
        self::assertEnough($hardware);

        if ($currentDisk !== null && $this->disk < $currentDisk) {
            throw new DockyardException('The disk of the Dockyard machine cannot shrink: it has :current GB.', ['current' => $currentDisk]);
        }

        $names = ['cpus' => new Message('CPUs'), 'memory' => new Message('memory (GB)'), 'disk' => new Message('disk (GB)')];

        foreach ($this->outOfRange($hardware, $currentDisk) as $field => [$minimum, $maximum]) {
            throw new DockyardException('The :what of the Dockyard machine must be between :minimum and :maximum on this Mac.', [
                'what' => $names[$field],
                'minimum' => $minimum,
                'maximum' => $maximum,
            ]);
        }
    }

    /**
     * The value out of its range, by field (cpus, memory, disk), for a form
     * to mark under the field: short, because the field already says what
     * it is. Empty when they all fit this Mac.
     *
     * @return array<'cpus'|'memory'|'disk', Message>
     */
    public function problems(Hardware $hardware, ?int $currentDisk = null): array
    {
        return array_map(
            fn (array $range) => new Message('Must be between :minimum and :maximum.', ['minimum' => $range[0], 'maximum' => $range[1]]),
            $this->outOfRange($hardware, $currentDisk),
        );
    }

    /**
     * The fields whose value is out of the range this Mac allows, with that
     * range, in the order of ranges().
     *
     * @return array<'cpus'|'memory'|'disk', array{int, int}>
     */
    private function outOfRange(Hardware $hardware, ?int $currentDisk): array
    {
        return array_filter(
            self::ranges($hardware, $currentDisk),
            fn (array $range, string $field) => $this->{$field} < $range[0] || $this->{$field} > $range[1],
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * The smallest value of each field: the disk of a machine that exists
     * ($currentDisk) cannot go below what it has.
     */
    public static function minimums(?int $currentDisk = null): self
    {
        return new self(self::MINIMUM_CPUS, self::MINIMUM_MEMORY, max(self::MINIMUM_DISK, $currentDisk ?? 0));
    }

    /**
     * The range each field allows on this Mac: the disk of a machine that
     * exists ($currentDisk) starts at what it has.
     *
     * @return array{cpus: array{int, int}, memory: array{int, int}, disk: array{int, int}}
     */
    private static function ranges(Hardware $hardware, ?int $currentDisk): array
    {
        $limits = self::limits($hardware);
        $minimums = self::minimums($currentDisk);

        return [
            'cpus' => [$minimums->cpus, $limits->cpus],
            'memory' => [$minimums->memory, $limits->memory],
            'disk' => [$minimums->disk, max($limits->disk, $currentDisk ?? 0)],
        ];
    }

    /**
     * The resources saved in config.json (`machine`), or null when they are
     * missing or not whole numbers.
     *
     * @param  array<string, mixed>|null  $machine
     */
    public static function fromSettings(?array $machine): ?self
    {
        $values = [$machine['cpu'] ?? null, $machine['memory'] ?? null, $machine['disk'] ?? null];

        foreach ($values as $value) {
            if (! is_int($value)) {
                return null;
            }
        }

        return new self(...$values);
    }

    /**
     * @return array{cpu: int, memory: int, disk: int}
     */
    public function toSettings(): array
    {
        return ['cpu' => $this->cpus, 'memory' => $this->memory, 'disk' => $this->disk];
    }
}
