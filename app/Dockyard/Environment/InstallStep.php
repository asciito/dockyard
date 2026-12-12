<?php

namespace App\Dockyard\Environment;

use App\Dockyard\Runtime\Resources;
use App\Dockyard\Support\Message;
use InvalidArgumentException;

/**
 * One step of an installation plan (DependencyInstaller): what Dockyard
 * does and with what. The assistant shows the whole plan before it asks
 * for permission, so each step says exactly what it installs or creates.
 */
final readonly class InstallStep
{
    /**
     * @param  list<string>  $formulae  with CheckFix::InstallFormulae or UpgradeFormulae, the Homebrew formulae it installs or updates
     * @param  Resources|null  $resources  with CheckFix::CreateMachine, the resources of the machine
     */
    private function __construct(
        public CheckFix $action,
        public array $formulae = [],
        public ?Resources $resources = null,
    ) {}

    public static function installHomebrew(): self
    {
        return new self(CheckFix::InstallHomebrew);
    }

    /**
     * @param  non-empty-list<string>  $formulae
     */
    public static function installFormulae(array $formulae): self
    {
        return new self(CheckFix::InstallFormulae, $formulae);
    }

    /**
     * @param  non-empty-list<string>  $formulae
     */
    public static function upgradeFormulae(array $formulae): self
    {
        return new self(CheckFix::UpgradeFormulae, $formulae);
    }

    public static function createMachine(Resources $resources): self
    {
        return new self(CheckFix::CreateMachine, resources: $resources);
    }

    public static function startMachine(): self
    {
        return new self(CheckFix::StartMachine);
    }

    /**
     * What the step does, as the plan and the log say it.
     */
    public function description(): Message
    {
        return match ($this->action) {
            CheckFix::InstallHomebrew => new Message('Install Homebrew from its official package. macOS asks for an administrator password.'),
            CheckFix::InstallFormulae => new Message('Install with Homebrew: :formulae.', ['formulae' => implode(', ', $this->formulae)]),
            CheckFix::UpgradeFormulae => new Message('Update with Homebrew, to the version Dockyard needs: :formulae.', ['formulae' => implode(', ', $this->formulae)]),
            CheckFix::CreateMachine => new Message('Create the Dockyard machine with :cpus CPUs, :memory GB of memory and :disk GB of disk, and start it.', [
                'cpus' => (int) $this->resources?->cpus,
                'memory' => (int) $this->resources?->memory,
                'disk' => (int) $this->resources?->disk,
            ]),
            CheckFix::StartMachine => new Message('Start the Dockyard machine.'),
            default => throw new InvalidArgumentException("[{$this->action->value}] is not a step of an installation."),
        };
    }
}
