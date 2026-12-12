<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Settings;
use App\Dockyard\Support\Message;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake(syncWithCarbon: true);
});

/**
 * Docker that does not answer $failures times, and then does; every other
 * process succeeds.
 */
function dockerAnswersAfter(int $failures): void
{
    $version = Process::sequence();

    for ($i = 0; $i < $failures; $i++) {
        $version->push(Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1));
    }

    $version->push(Process::result('29.1.0'))->dontFailWhenEmpty();

    test()->fakeDocker(results: ["*'version' '--format'*" => $version]);
}

/**
 * Make Docker answer as the launch does, waiting
 * config dockyard.launch.docker_timeout seconds at most.
 *
 * @param  (callable(Message): void)|null  $step
 */
function wakeDocker(?callable $step = null): void
{
    app(Runtimes::class)->wake(config('dockyard.launch.docker_timeout'), step: $step);
}

/**
 * The steps wakeDocker() reports, in English.
 *
 * @return list<string>
 */
function wakeSteps(): array
{
    $steps = [];
    wakeDocker(function (Message $step) use (&$steps) {
        $steps[] = $step->english();
    });

    return $steps;
}

test('a docker that already answers is not woken', function () {
    dockerAnswersAfter(0);
    userDockerContext($this->userHome, 'desktop-linux', "unix://{$this->userHome}/.docker/run/docker.sock");
    $this->host->shouldNotReceive('openInBackground');

    expect(wakeSteps())->toBe([]);
});

test('each engine of the user is opened with its app and then waited for', function (string $context, string $socket, string $application, string $name) {
    dockerAnswersAfter(3);
    userDockerContext($this->userHome, $context, "unix://{$this->userHome}/{$socket}");
    $this->host->shouldReceive('openInBackground')->once()->with($application)->andReturnTrue();

    expect(wakeSteps())->toBe(["Opening {$name}…", 'Waiting for Docker…']);
})->with([
    'docker desktop' => ['desktop-linux', '.docker/run/docker.sock', 'Docker', 'Docker Desktop'],
    'orbstack' => ['orbstack', '.orbstack/run/docker.sock', 'OrbStack', 'OrbStack'],
    'rancher desktop' => ['rancher-desktop', '.rd/docker.sock', 'Rancher Desktop', 'Rancher Desktop'],
]);

test('a colima of the user is started with its own profile and home', function () {
    dockerAnswersAfter(1);
    userDockerContext($this->userHome, 'colima-work', userColima($this->userHome, 'work', "cpu: 2\n"));

    expect(wakeSteps())->toBe(['Opening Colima…', 'Waiting for Docker…']);

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$this->colimaBinary, 'start', 'work']
        && $p->environment['COLIMA_HOME'] === "{$this->userHome}/.colima"
        && $p->environment['LIMA_HOME'] === false);
});

test('an engine it does not know is not opened, only waited for', function () {
    dockerAnswersAfter(2);
    userDockerContext($this->userHome, 'remote', 'tcp://10.0.0.2:2376');
    $this->host->shouldNotReceive('openInBackground');

    expect(wakeSteps())->toBe(['Waiting for Docker…']);
});

test('an engine that cannot be opened fails at once, without waiting', function () {
    dockerAnswersAfter(100);
    userDockerContext($this->userHome, 'orbstack', "unix://{$this->userHome}/.orbstack/run/docker.sock");
    $this->host->shouldReceive('openInBackground')->andReturnFalse();

    expect(fn () => wakeDocker())
        ->toThrow(DockyardException::class, 'OrbStack could not be opened.');

    Sleep::assertNeverSlept();
});

test('waiting ends with a failure when docker does not answer in time', function () {
    dockerAnswersAfter(1000);
    userDockerContext($this->userHome, 'remote', 'tcp://10.0.0.2:2376');

    expect(fn () => wakeDocker())
        ->toThrow(DockyardException::class, 'Docker did not answer within 2 minutes.');
});

test('the dockyard machine is woken by starting it', function () {
    app(Settings::class)->useMachine(new Resources(2, 4, 60), ['/Users/jane']);
    $this->fakeDocker(results: [
        $this->colimaCommand("'list' '--json'*") => Process::result(json_encode(['name' => 'dockyard', 'status' => 'Stopped'])."\n"),
        "*'version' '--format'*" => Process::sequence()
            ->push(Process::result(exitCode: 1))
            ->push(Process::result('29.1.0')),
    ]);

    expect(wakeSteps())->toBe(['Starting the Dockyard machine…', 'Waiting for Docker…']);

    Process::assertRan(fn (PendingProcess $p) => str_ends_with((string) ((array) $p->command)[0], '/colima') && ((array) $p->command)[1] === 'start');
});

test('a dockyard machine deleted outside dockyard fails at once, without waiting', function () {
    app(Settings::class)->useMachine(new Resources(2, 4, 60), ['/Users/jane']);
    $this->fakeDocker(results: [
        $this->colimaCommand("'list' '--json'*") => Process::result(''),
        $this->dockerCommand() => Process::result(exitCode: 1),
        $this->colimaCommand() => Process::result(exitCode: 1),
    ]);

    expect(fn () => wakeDocker())
        ->toThrow(DockyardException::class, 'it was deleted outside Dockyard');

    Sleep::assertNeverSlept();
});
