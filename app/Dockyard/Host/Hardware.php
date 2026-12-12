<?php

namespace App\Dockyard\Host;

use App\Dockyard\Support\Bytes;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\Process;

/**
 * What this Mac has to give a virtual machine: its cores, its memory, the
 * free space of the disk that holds the Dockyard home and whether it runs
 * Rosetta. The limits of the Dockyard machine come from here. Memory and
 * disk are whole GB. Dockyard runs only on Apple silicon with macOS 15 or
 * later, so the processor and the virtualization framework are never in
 * doubt.
 */
class Hardware
{
    /** Where macOS keeps Rosetta once it is installed. */
    private const ROSETTA = '/Library/Apple/usr/libexec/oah/libRosettaRuntime';

    public function __construct(private readonly Paths $paths) {}

    /**
     * The cores of this Mac, or 0 when macOS does not say.
     */
    public function cores(): int
    {
        return (int) trim($this->sysctl('hw.ncpu'));
    }

    /**
     * The memory of this Mac, in GB rounded down, or 0 when macOS does not say.
     */
    public function memory(): int
    {
        return intdiv((int) trim($this->sysctl('hw.memsize')), Bytes::PER_GB);
    }

    /**
     * The free space, in GB rounded down, of the disk that holds the
     * Dockyard home (or its nearest folder that exists).
     */
    public function freeDisk(): int
    {
        $folder = $this->paths->home();

        while (! is_dir($folder) && $folder !== dirname($folder)) {
            $folder = dirname($folder);
        }

        $free = @disk_free_space($folder);

        return $free === false ? 0 : (int) floor($free / Bytes::PER_GB);
    }

    /**
     * Whether Rosetta is installed, so a virtual machine can run images
     * built for Intel with it.
     */
    public function hasRosetta(): bool
    {
        return is_file(self::ROSETTA);
    }

    private function sysctl(string $name): string
    {
        $result = Process::timeout(5)->run(['sysctl', '-n', $name]);

        return $result->successful() ? $result->output() : '';
    }
}
