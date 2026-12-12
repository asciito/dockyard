<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Environment\CheckId;
use App\Dockyard\Environment\Onboarding;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Settings;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake(syncWithCarbon: true);
    installDockerCli($this->dockerBinary);
    userDockerContext($this->userHome, 'remote', 'tcp://10.0.0.2:2376');
    app(Settings::class)->update(['start_router_on_launch' => true]);
    $this->started = [];
    $this->fakeDocker();
});

/**
 * Docker answers after $failures tries. Every operation the launch starts
 * ends at once, in the order kept in $started: those in $failing fail.
 *
 * @param  list<string>  $failing  operation keys
 * @param  list<string>  $started
 */
function fakeLaunch(array &$started, int $dockerFailures = 0, array $failing = []): void
{
    $version = Process::sequence();

    for ($i = 0; $i < $dockerFailures; $i++) {
        $version->push(Process::result(exitCode: 1));
    }

    $version->push(Process::result('29.1.0'))->dontFailWhenEmpty();

    test()->fakeDocker(results: [
        "*'version' '--format'*" => $version,
        ...test()->operationLaunches(function (PendingProcess $process) use (&$started, $failing) {
            $operation = collect((array) $process->command)->first(fn (string $argument) => str_starts_with($argument, '--operation='));

            if ($operation !== null) {
                $key = OperationKey::parse(substr($operation, strlen('--operation=')));
                $started[] = $key->value();
                $failed = in_array($key->value(), $failing, true);
                app(Operations::class)->finish($key, ! $failed, $failed ? new Message('Port 8080 is already allocated.') : null);
            }

            return Process::result("4242\n");
        }),
    ]);
}

/**
 * Run the launch as the app does: as the `launch` operation.
 */
function launch(): mixed
{
    JsonFile::write(app(Paths::class)->operation('launch'), OperationState::started(OperationLabel::StartingDockyard, notify: true)->toArray());

    return test()->artisan('dockyard:launch', ['--operation' => 'launch']);
}

function markToStart(string ...$names): void
{
    foreach ($names as $name) {
        str_starts_with($name, 'addon:')
            ? app(Dockyard::class)->startAddonOnLaunch(substr($name, 6))
            : app(Dockyard::class)->startOnLaunch($name);
    }
}

test('it starts the router, then the marked add ons, then the marked projects', function () {
    $this->linked('shop');
    $this->linked('blog');
    $this->linked('unmarked');
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    markToStart('shop', 'blog', 'addon:cache');
    fakeLaunch($this->started);

    launch()->assertSuccessful();

    expect($this->started)->toBe(['router', 'addon:cache', 'project:blog', 'project:shop'])
        ->and(app(Operations::class)->state(OperationKey::launch())->successful)->toBeTrue()
        ->and(app(Operations::class)->state(OperationKey::project('shop'))->notify)->toBeFalse();
});

test('a docker that does not answer is woken and waited for, and the steps are published', function () {
    $this->linked('shop');
    markToStart('shop');
    fakeLaunch($this->started, dockerFailures: 3);

    launch()
        ->expectsOutputToContain('Waiting for Docker…')
        ->expectsOutputToContain('Docker is answering.')
        ->assertSuccessful();

    expect($this->started)->toBe(['router', 'project:shop'])
        ->and(app(Operations::class)->state(OperationKey::launch())->step)->toBeNull();
});

test('it starts nothing when docker does not answer in time', function () {
    $this->linked('shop');
    markToStart('shop');
    fakeLaunch($this->started, dockerFailures: 1000);

    launch()
        ->expectsOutputToContain('Docker did not answer within 2 minutes.')
        ->assertFailed();

    expect($this->started)->toBe([])
        ->and(app(Operations::class)->state(OperationKey::launch())->message?->english())->toBe('Docker did not answer within 2 minutes.');
});

test('it fails at once and starts nothing when docker could not be opened', function () {
    userDockerContext($this->userHome, 'orbstack', "unix://{$this->userHome}/.orbstack/run/docker.sock");
    $this->host->shouldReceive('openInBackground')->andReturnFalse();
    fakeLaunch($this->started, dockerFailures: 1000);

    launch()->expectsOutputToContain('OrbStack could not be opened.')->assertFailed();

    expect($this->started)->toBe([]);
    Sleep::assertNeverSlept();
});

test('one that fails does not stop the rest, and the failure names it', function () {
    $this->linked('shop');
    $this->linked('blog');
    markToStart('shop', 'blog');
    fakeLaunch($this->started, failing: ['project:blog']);

    launch()->expectsOutputToContain('Could not start blog.')->assertFailed();

    expect($this->started)->toBe(['router', 'project:blog', 'project:shop'])
        ->and(app(Operations::class)->state(OperationKey::project('shop'))->successful)->toBeTrue();
});

test('a project marked or removed while the router is waited for counts for this launch', function () {
    $this->linked('shop');
    $this->linked('blog');
    markToStart('blog');
    $this->fakeDocker(results: $this->operationLaunches(function (PendingProcess $process) {
        $operation = collect((array) $process->command)->first(fn (string $argument) => str_starts_with($argument, '--operation='));
        $key = OperationKey::parse(substr((string) $operation, strlen('--operation=')));
        $this->started[] = $key->value();

        if ($key->value() !== 'router') {
            app(Operations::class)->finish($key, true);
        }

        return Process::result("4242\n");
    }));
    Sleep::whenFakingSleep(function () {
        if (app(Operations::class)->running(OperationKey::router())) {
            markToStart('shop');
            app(Dockyard::class)->unlinkWithoutStopping('blog');
            app(Operations::class)->finish(OperationKey::router(), true);
        }
    });

    launch()->assertSuccessful();

    expect($this->started)->toBe(['router', 'project:shop']);
});

test('what already has an operation running is not started again', function () {
    $this->linked('shop');
    markToStart('shop');
    $this->startOperation(OperationKey::project('shop'));
    fakeLaunch($this->started);

    launch()->assertSuccessful();

    expect($this->started)->toBe(['router']);
});

test('the router is left alone when it does not start on launch', function () {
    app(Settings::class)->update(['start_router_on_launch' => false]);
    $this->linked('shop');
    markToStart('shop');
    fakeLaunch($this->started);

    launch()->assertSuccessful();

    expect($this->started)->toBe(['project:shop']);
});

test('it waits for a teardown still running before anything else', function () {
    $this->startOperation(OperationKey::teardown(), OperationLabel::StoppingEverything);
    Sleep::whenFakingSleep(fn () => $this->endOperationProcess(OperationKey::teardown()));
    fakeLaunch($this->started);

    launch()->expectsOutputToContain('Waiting for everything to stop…')->assertSuccessful();

    expect($this->started)->toBe(['router']);
});

test('it starts nothing when a teardown still running does not end in time', function () {
    $this->startOperation(OperationKey::teardown(), OperationLabel::StoppingEverything);
    fakeLaunch($this->started);

    launch()->expectsOutputToContain('Stopping everything did not end within 2 minutes.')->assertFailed();

    expect($this->started)->toBe([])
        ->and(app(Operations::class)->state(OperationKey::launch())->message?->english())->toBe('Stopping everything did not end within 2 minutes.');
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('{{.Server.Version}}', (array) $p->command, true));
});

test('it fails at once, starts nothing and leaves the assistant to open when something mandatory is missing', function () {
    unlink($this->dockerBinary);
    fakeLaunch($this->started);

    $this->artisan('dockyard:launch', ['--operation' => 'launch'])
        ->expectsOutputToContain('There is no docker command on this Mac.')
        ->assertFailed();

    expect($this->started)->toBe([])
        ->and(app(Onboarding::class)->pendingCheck())->toBe(CheckId::Docker);
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('version', (array) $p->command, true));
});

test('with the dockyard machine, missing tools stop it before it waits for the machine', function () {
    $this->useDockyardMachine();
    fakeLaunch($this->started);

    $this->artisan('dockyard:launch')
        ->expectsOutputToContain('Not installed with Homebrew: colima, docker, docker-compose, docker-buildx.')
        ->assertFailed();

    expect(app(Onboarding::class)->pendingCheck())->toBe(CheckId::Tools);
});

test('once the mandatory checks pass, the assistant no longer opens on them', function () {
    app(Onboarding::class)->needsAttention(CheckId::Docker);
    fakeLaunch($this->started);

    $this->artisan('dockyard:launch')->assertSuccessful();

    expect(app(Onboarding::class)->pendingCheck())->toBeNull();
});
