<?php

use App\Desktop\ChangeWatcher;
use App\Desktop\DockerStatusPublisher;
use App\Dockyard\Docker\SharedDockerStatus;
use App\Dockyard\Dockyard;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/**
 * `docker events` that stays connected for $ticks checks, printing one
 * line per check from $events.
 *
 * @param  list<string>  $events
 */
function dockerEvents(int $ticks = 100, array $events = []): array
{
    $process = Process::describe()->iterations($ticks);

    foreach ($events as $line) {
        $process->output($line);
    }

    return ["*'events'*" => $process];
}

function publishedStatus(): ?array
{
    return app(SharedDockerStatus::class)->current();
}

function isListing(PendingProcess $process): bool
{
    return is_array($process->command) && array_slice($process->command, 1, 2) === ['ps', '-a'];
}

test('publishes the containers of each Compose project when it starts', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running', 'db' => 'exited']], results: dockerEvents());
    $publisher = app(DockerStatusPublisher::class);

    $publisher->tick();

    $status = publishedStatus();
    expect($status['available'])->toBeTrue()
        ->and(array_keys($status['containers']))->toBe(['shop'])
        ->and(array_column($status['containers']['shop'], 'state', 'service'))->toBe(['web' => 'running', 'db' => 'exited']);
});

test('remembers as running a project whose name is only digits', function () {
    $this->fakeDocker(containers: ['2024' => ['web' => 'running'], 'shop' => ['web' => 'exited']], results: dockerEvents());

    app(DockerStatusPublisher::class)->tick();

    expect(app(SharedDockerStatus::class)->lastRunning())->toBe(['2024']);
});

test('remembers as running, and checks the site of, a project that keeps restarting', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'restarting']], results: dockerEvents());
    $publisher = app(DockerStatusPublisher::class);

    $publisher->tick();

    expect(app(SharedDockerStatus::class)->lastRunning())->toBe(['shop'])
        ->and(app(SharedDockerStatus::class)->running())->toBe(['shop']);
});

test('the status is stale once the publisher stops', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents());
    $publisher = app(DockerStatusPublisher::class);
    $publisher->tick();

    $publisher->stop();

    expect(publishedStatus())->toBeNull()
        ->and(app(Paths::class)->dockerStatus())->toBeFile();
});

test('a container event publishes what changed', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents(events: ['', 'die']));
    $publisher = app(DockerStatusPublisher::class);
    $publisher->tick();
    $publisher->tick();
    expect(publishedStatus()['containers']['shop'][0]['state'])->toBe('running');

    $this->fakeDocker(containers: ['shop' => ['web' => 'exited']]);
    $publisher->tick();

    expect(publishedStatus()['containers']['shop'][0]['state'])->toBe('exited');
});

test('docker events is replaced once it printed too much, and the gap is listed', function () {
    $this->fakeDocker(results: dockerEvents(events: ['', str_repeat('start', 14_000)]));
    $publisher = app(DockerStatusPublisher::class);
    $publisher->tick();
    $publisher->tick();
    Process::assertRanTimes(fn (PendingProcess $process) => str_contains(implode(' ', $process->command), 'events'), 1);

    $publisher->tick();

    Process::assertRanTimes(fn (PendingProcess $process) => str_contains(implode(' ', $process->command), 'events'), 2);
    Process::assertRanTimes(isListing(...), 3);
});

test('listing the same containers again leaves the file untouched, so nothing refreshes', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents(events: ['', 'start']));
    $publisher = app(DockerStatusPublisher::class);
    $watcher = app(ChangeWatcher::class);
    $publisher->tick();
    $watcher->changed();

    $publisher->tick();

    Process::assertRanTimes(isListing(...), 2);
    expect($watcher->changed())->toBeFalse();
});

test('lists again once a minute without events', function () {
    $this->freezeTime();
    $this->fakeDocker(results: dockerEvents());
    $publisher = app(DockerStatusPublisher::class);
    $publisher->tick();

    $this->travel(59)->seconds();
    $publisher->tick();
    Process::assertRanTimes(isListing(...), 1);

    $this->travel(1)->seconds();
    $publisher->tick();
    Process::assertRanTimes(isListing(...), 2);
});

test('Docker going away is published, and so is Docker coming back', function () {
    $this->freezeTime();
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents(ticks: 1));
    $publisher = app(DockerStatusPublisher::class);
    $publisher->tick();

    $this->fakeDocker(results: ["*'ps' '-a'*" => Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1)]);
    $publisher->tick();
    $publisher->tick();
    expect(publishedStatus()['available'])->toBeTrue();

    $this->travel(10)->seconds();
    $publisher->tick();
    expect(publishedStatus())->toBe(['available' => false, 'containers' => []]);

    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents());
    $this->travel(10)->seconds();
    $publisher->tick();
    expect(publishedStatus()['available'])->toBeTrue();
});

test('a listing that hangs counts as Docker not answering, without holding up the supervisor', function () {
    $this->freezeTime();
    $this->fakeDocker(results: [...dockerEvents(), "*'ps' '-a'*" => Process::describe()->iterations(1000)]);
    $publisher = app(DockerStatusPublisher::class);
    $publisher->tick();
    expect(publishedStatus())->toBeNull();

    $this->travel(15)->seconds();
    $publisher->tick();

    expect(publishedStatus())->toBe(['available' => false, 'containers' => []]);
});

test('a single listing that times out after Docker answered is tried again before Docker counts as down', function () {
    $this->freezeTime();
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents(ticks: 2));
    $publisher = app(DockerStatusPublisher::class);
    $publisher->tick();

    $this->fakeDocker(results: [...dockerEvents(), "*'ps' '-a'*" => Process::describe()->iterations(1000)]);
    $this->travel(60)->seconds();
    $publisher->tick();
    $this->travel(15)->seconds();
    $publisher->tick();
    $this->travel(5)->seconds();
    $publisher->tick();
    Process::assertRanTimes(isListing(...), 1);
    expect(publishedStatus()['available'])->toBeTrue();

    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents());
    $this->travel(5)->seconds();
    $publisher->tick();

    Process::assertRanTimes(isListing(...), 1);
    expect(publishedStatus()['available'])->toBeTrue();
});

test('two listings in a row that fail after Docker answered publish Docker as down', function () {
    $this->freezeTime();
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents());
    $publisher = app(DockerStatusPublisher::class);
    $publisher->tick();

    $this->fakeDocker(results: [...dockerEvents(), "*'ps' '-a'*" => Process::describe()->iterations(1000)]);
    $this->travel(60)->seconds();
    $publisher->tick();
    $this->travel(15)->seconds();
    $publisher->tick();
    $this->travel(10)->seconds();
    $publisher->tick();
    $this->travel(15)->seconds();
    $publisher->tick();

    expect(publishedStatus())->toBe(['available' => false, 'containers' => []]);
});

test('a listing that fails while it is collected counts as Docker not answering', function () {
    app(Paths::class)->ensure();
    $listing = Mockery::mock(InvokedProcess::class);
    $listing->shouldReceive('running')->andReturnFalse();
    $listing->shouldReceive('wait')->andThrow(new RuntimeException('Docker went away'));
    $dockyard = $this->mock(Dockyard::class);
    $dockyard->shouldReceive('holdDockerStatus')->andReturn(FileLock::acquire(app(Paths::class)->dockerStatusLock()));
    $dockyard->shouldReceive('containerEvents')->andThrow(new RuntimeException('Docker went away'));
    $dockyard->shouldReceive('startListingContainers')->andReturn($listing);
    $dockyard->shouldReceive('publishDockerStatus')->once()->with(null);

    app(DockerStatusPublisher::class)->tick();
});

test('only one supervisor publishes', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: dockerEvents());
    app(Paths::class)->ensure();
    $other = FileLock::acquire(app(Paths::class)->dockerStatusLock());

    app(DockerStatusPublisher::class)->tick();

    Process::assertDidntRun(isListing(...));
    expect(app(Paths::class)->dockerStatus())->not->toBeFile();
    $other->release();
});
