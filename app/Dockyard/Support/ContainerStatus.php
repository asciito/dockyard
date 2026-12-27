<?php

namespace App\Dockyard\Support;

use App\Dockyard\Docker\Docker;

/**
 * The state of a Compose project (a project or an add-on) from its
 * containers: running when all of them run, stopped when none was started,
 * partial in between, and unknown when Docker does not answer. A service the
 * user stopped by hand is left out: the project runs without it. A container
 * that keeps restarting (Docker starts it again each time it exits) does not
 * run, but it is not stopped either: it can be stopped.
 *
 * @phpstan-import-type Container from Docker
 */
final readonly class ContainerStatus
{
    /** The states of a container that does not run and will not on its own. */
    private const STOPPED_STATES = ['created', 'exited', 'dead', 'removing'];

    /**
     * @param  list<Container>  $containers
     * @param  list<string>  $stoppedByUser  the services the user stopped by hand that are still stopped
     * @param  int  $restarting  how many containers keep restarting
     */
    private function __construct(
        public RunState $state,
        public int $running,
        public int $total,
        public array $containers,
        public array $stoppedByUser = [],
        public int $restarting = 0,
    ) {}

    /**
     * Whether $container does not run and will not on its own.
     *
     * @param  Container  $container
     */
    public static function isStopped(array $container): bool
    {
        return in_array($container['state'], self::STOPPED_STATES, true);
    }

    /**
     * $stoppedByUser names the services the user stopped by hand. One that
     * something started since counts as any other.
     *
     * @param  list<Container>  $containers
     * @param  list<string>  $stoppedByUser
     */
    public static function summarize(array $containers, array $stoppedByUser = []): self
    {
        $total = count($containers);
        $running = count(array_filter($containers, fn (array $container) => $container['state'] === 'running'));

        $restarting = count(array_filter($containers, fn (array $container) => $container['state'] === 'restarting'));

        $started = array_filter($containers, fn (array $container) => ! self::isStopped($container));
        $stoppedByUser = array_values(array_filter($stoppedByUser, fn (string $service) => ! in_array($service, array_column($started, 'service'), true)));
        $leftOut = count(array_filter($containers, fn (array $container) => in_array($container['service'], $stoppedByUser, true)));

        $state = match (true) {
            $started === [] => RunState::Stopped,
            $running === $total - $leftOut => RunState::Running,
            default => RunState::Partial,
        };

        return new self($state, $running, $total, $containers, $stoppedByUser, $restarting);
    }

    /**
     * What is known when Docker does not answer: nothing.
     */
    public static function unknown(): self
    {
        return new self(RunState::Unknown, 0, 0, []);
    }

    /**
     * How many services to say, next to the state, that the user stopped by
     * hand: none when the whole project is stopped, since that says it all.
     */
    public function stoppedByUserCount(): int
    {
        return $this->state->isStopped() ? 0 : count($this->stoppedByUser);
    }

    /**
     * What to say next to the state of a project, in the language of the
     * interface, «1 se reinicia en bucle · 1 detenido por ti», or null when
     * there is nothing to say.
     */
    public function note(): ?string
    {
        $stopped = $this->stoppedByUserCount();

        $notes = array_filter([
            $this->restarting === 0 ? null : trans_choice('{1} :count keeps restarting|[2,*] :count keep restarting', $this->restarting),
            $stopped === 0 ? null : trans_choice('{1} :count stopped by you|[2,*] :count stopped by you', $stopped),
        ]);

        return $notes === [] ? null : implode(' · ', $notes);
    }

    /**
     * The same for an add-on, which has one container: only that it keeps
     * restarting.
     */
    public function addonNote(): ?string
    {
        return $this->restarting === 0 ? null : __('Keeps restarting');
    }
}
