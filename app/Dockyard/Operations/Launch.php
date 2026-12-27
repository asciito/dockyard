<?php

namespace App\Dockyard\Operations;

use App\Dockyard\Environment\Check;
use App\Dockyard\Environment\EnvironmentChecks;
use App\Dockyard\Environment\Onboarding;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Settings;
use App\Dockyard\Support\Message;
use App\Models\Addon;
use App\Models\Project;
use Illuminate\Container\Attributes\Config;

/**
 * What Dockyard starts when it opens, in order: it asks the mandatory
 * environment checks first, and fails at once when one fails, leaving it
 * for the setup assistant to open on; it waits for a teardown still
 * running, makes Docker answer (opening it when it does not), starts the
 * router when it starts on launch, then the marked add-ons and, last, the
 * marked projects: a project usually needs its database. Each of those is
 * its own operation, the one their «Start» button launches, so its card
 * says «Starting…», it can be cancelled and what the user already launched
 * is not started twice. One that fails does not stop the rest.
 */
class Launch
{
    /** How long a teardown still running (⌘Q right before opening again) is waited for, here and by `dockyard:router up`. */
    public const TEARDOWN_WAIT_SECONDS = 120;

    /** How long each operation it starts is waited for: pulling images can take a while. */
    private const OPERATION_WAIT_SECONDS = 1800;

    public function __construct(
        private readonly Operations $operations,
        private readonly Runtimes $runtimes,
        private readonly Settings $settings,
        private readonly EnvironmentChecks $checks,
        private readonly Onboarding $onboarding,
        #[Config('dockyard.launch.docker_timeout')]
        private readonly int $dockerTimeout,
    ) {}

    /**
     * The step a launch starts in, written when it is dispatched: until its
     * process publishes its own, a window that paints meanwhile already
     * knows it is getting Docker ready (the launch layer needs a step).
     */
    public static function firstStep(): Message
    {
        return new Message('Waiting for Docker…');
    }

    /**
     * Whether opening Dockyard has anything to start: the router, a marked
     * project or add-on, or the Dockyard machine, which starts every time.
     */
    public function isNeeded(): bool
    {
        return $this->settings->startRouterOnLaunch()
            || $this->settings->runtimeMode() === RuntimeMode::Managed
            || Project::query()->where('start_on_launch', true)->exists()
            || Addon::query()->where('start_on_launch', true)->exists();
    }

    /**
     * Run the launch. $step hears each step of getting Docker ready, and
     * null once it answers; $output, what the engine prints.
     *
     * @param  callable(?Message): void  $step
     *
     * @throws DockyardException when a mandatory check fails or Docker could not be woken, at once, when a teardown still running or Docker did not end or answer in time (then nothing starts), or when something marked did not start
     */
    public function run(callable $step, ?callable $output = null): void
    {
        $this->assertMandatoryChecksPass();

        if ($this->operations->running(OperationKey::teardown())) {
            $step(new Message('Waiting for everything to stop…'));

            if (! $this->operations->wait(OperationKey::teardown(), self::TEARDOWN_WAIT_SECONDS)) {
                throw new DockyardException('Stopping everything did not end within :minutes minutes.', ['minutes' => (int) ceil(self::TEARDOWN_WAIT_SECONDS / 60)]);
            }
        }

        $this->runtimes->wake($this->dockerTimeout, step: $step, output: $output);
        $step(null);

        $this->operations->startInOrder([
            fn () => $this->settings->startRouterOnLaunch() ? [OperationRequest::router()] : [],
            fn () => Addon::query()->where('start_on_launch', true)->orderBy('name')->get()
                ->map(fn (Addon $addon) => OperationRequest::addon($addon))->values()->all(),
            fn () => Project::query()->where('start_on_launch', true)->orderByRaw('lower(name)')->get()
                ->map(fn (Project $project) => OperationRequest::project($project))->values()->all(),
        ], self::OPERATION_WAIT_SECONDS);
    }

    /**
     * Fail at once, without waiting for Docker, when this Mac lacks
     * something Dockyard cannot open without (EnvironmentChecks::mandatory()):
     * the first one that fails is left for the setup assistant to open on.
     *
     * @throws DockyardException naming every one that fails
     */
    private function assertMandatoryChecksPass(): void
    {
        $failed = array_values(array_filter($this->checks->mandatory(), fn (Check $check) => $check->blocks()));

        if ($failed === []) {
            $this->onboarding->clearPending();

            return;
        }

        $this->onboarding->needsAttention($failed[0]->id);

        throw new DockyardException("Dockyard lacks something it needs. Open Dockyard to fix it:\n:checks", [
            'checks' => array_map(fn (Check $check) => new Message(':title: :explanation', ['title' => $check->id->title(), 'explanation' => $check->explanation]), $failed),
        ]);
    }

    /**
     * Cancel a launch still running, waiting for Docker or for what it
     * started. Those operations are not cancelled: the teardown that calls
     * this stops what they start. False when there is no launch running.
     */
    public function cancel(): bool
    {
        return $this->operations->cancel(OperationKey::launch());
    }
}
