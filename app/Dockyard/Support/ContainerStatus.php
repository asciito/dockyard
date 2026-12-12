<?php

namespace App\Dockyard\Support;

use App\Dockyard\Docker\Docker;

/**
 * The state of a Compose project (a project or an add-on) from its
 * containers: running when all of them run, stopped when none does, and
 * unknown when Docker does not answer.
 *
 * @phpstan-import-type Container from Docker
 */
final readonly class ContainerStatus
{
    /**
     * @param  list<Container>  $containers
     */
    private function __construct(
        public RunState $state,
        public int $running,
        public int $total,
        public array $containers,
    ) {}

    /**
     * @param  list<Container>  $containers
     */
    public static function summarize(array $containers): self
    {
        $total = count($containers);
        $running = count(array_filter($containers, fn (array $container) => $container['state'] === 'running'));

        $state = match (true) {
            $running === 0 => RunState::Stopped,
            $running === $total => RunState::Running,
            default => RunState::Partial,
        };

        return new self($state, $running, $total, $containers);
    }

    /**
     * What is known when Docker does not answer: nothing.
     */
    public static function unknown(): self
    {
        return new self(RunState::Unknown, 0, 0, []);
    }
}
