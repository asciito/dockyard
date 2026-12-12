<?php

use App\Desktop\Supervision\AppWatchdog;
use App\Desktop\Supervisor;
use App\Dockyard\Docker\SharedDockerStatus;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Settings;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Events\StateChanged;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\MenuBar;
use Native\Desktop\Facades\Notification;

beforeEach(function () {
    $this->fakeDocker(results: [...$this->operationLaunches(), ...$this->siteProbeResults()]);
});

test('the first check tells the windows once, for those opened before its baseline', function () {
    Event::fake([StateChanged::class]);
    $supervisor = app(Supervisor::class);

    $supervisor->tick();
    $this->travel(1)->seconds();
    $supervisor->tick();

    Event::assertDispatchedTimes(StateChanged::class, 1);
});

test('broadcasts a change at once and holds later ones for a second', function () {
    $this->freezeTime();
    Event::fake([StateChanged::class]);
    $supervisor = app(Supervisor::class);
    $operations = app(Operations::class);
    $supervisor->tick();
    $this->travel(1)->seconds();

    $this->startOperation(OperationKey::project('shop'));
    $supervisor->tick();
    $operations->finish(OperationKey::project('shop'), true);
    $supervisor->tick();
    Event::assertDispatchedTimes(StateChanged::class, 2);

    $this->travel(1)->seconds();
    $supervisor->tick();
    Event::assertDispatchedTimes(StateChanged::class, 3);
});

test('a change whose broadcast failed goes out again once the second passes', function () {
    Exceptions::fake();
    $broadcasts = 0;
    Event::listen(StateChanged::class, function () use (&$broadcasts) {
        if (++$broadcasts === 1) {
            throw new RuntimeException('The windows could not be reached.');
        }
    });
    $supervisor = app(Supervisor::class);

    $supervisor->tick();
    $this->travel(1)->seconds();
    $supervisor->tick();

    expect($broadcasts)->toBe(2);
});

test('broadcasts a change in what Docker runs in the tick that publishes it', function () {
    Event::fake([StateChanged::class]);
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
        "*'events'*" => Process::describe()->output('')->output('die')->iterations(100),
    ]);
    $supervisor = app(Supervisor::class);
    $supervisor->tick();
    $this->travel(1)->seconds();
    $supervisor->tick();
    Event::assertDispatchedTimes(StateChanged::class, 1);

    $this->fakeDocker(containers: ['shop' => ['web' => 'exited']]);
    $supervisor->tick();

    Event::assertDispatchedTimes(StateChanged::class, 2);
});

test('broadcasts the check of a site in the tick that publishes it, without requesting the site', function () {
    $this->freezeTime();
    Event::fake([StateChanged::class]);
    Http::fake();
    $project = $this->linked('shop');
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [
        "*'events'*" => Process::describe()->iterations(100),
        ...$this->siteProbeResults(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]]),
    ]);
    $supervisor = app(Supervisor::class);
    $supervisor->tick();
    Event::assertDispatchedTimes(StateChanged::class, 1);

    $this->travel(1)->seconds();
    $supervisor->tick();

    Event::assertDispatchedTimes(StateChanged::class, 2);
    expect(app(Dockyard::class)->siteCheck($project))->toMatchArray(['reachable' => true, 'status' => 200]);
    Http::assertNothingSent();
});

test('a thumbnail run starts once a thumbnail is due, and leaves Docker and the sites to the run', function () {
    $this->linked('shop');
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [...$this->operationLaunches(), ...$this->siteProbeResults()]);
    Http::fake();
    $supervisor = app(Supervisor::class);
    $supervisor->tick();
    $this->assertOperationNotLaunched(OperationKey::thumbnails());

    $this->travel(60)->seconds();
    $supervisor->tick();

    Process::assertRan(isThumbnailRun(...));
    Http::assertNothingSent();
});

test('no thumbnail run starts while none is due', function (Closure $arrange) {
    $this->linked('shop');
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: $this->siteProbeResults());
    $arrange();
    $supervisor = app(Supervisor::class);
    $supervisor->tick();

    $this->travel(60)->seconds();
    $supervisor->tick();

    $this->assertOperationNotLaunched(OperationKey::thumbnails());
})->with([
    'a fresh thumbnail' => fn () => file_put_contents(app(Paths::class)->thumbnail('shop'), 'jpeg'),
    'stopped containers' => fn () => test()->fakeDocker(containers: ['shop' => ['web' => 'exited']]),
    'captures turned off' => fn () => app(Settings::class)->update(['thumbnail_interval' => 0]),
]);

test('no thumbnail run starts once Docker stops answering, though its projects were running', function () {
    $this->linked('shop');
    $this->publishDockerStatus(['shop' => ['web' => 'running']]);
    $supervisor = app(Supervisor::class);
    $supervisor->tick();

    $this->publishDockerStatus(available: false);
    $this->travel(60)->seconds();
    $supervisor->tick();

    $this->assertOperationNotLaunched(OperationKey::thumbnails());
    expect(app(SharedDockerStatus::class)->lastRunning())->toBe(['shop']);
});

test('a capture that left the thumbnail due is not tried again before the interval passes', function () {
    $this->linked('shop');
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']], results: [...$this->operationLaunches(), ...$this->siteProbeResults()]);
    Http::fake(['*' => Http::response('<h1>Shop</h1>')]);
    $supervisor = app(Supervisor::class);
    $supervisor->tick();
    $this->travel(60)->seconds();
    $supervisor->tick();
    app(Operations::class)->finish(OperationKey::thumbnails(), false, new Message('The capture failed.'));

    $this->travel(60)->seconds();
    $supervisor->tick();
    Process::assertRanTimes(isThumbnailRun(...), 1);

    $this->travel(10)->minutes();
    $supervisor->tick();
    Process::assertRanTimes(isThumbnailRun(...), 2);
});

test('a requested quit stops everything then quits the app', function () {
    requestQuit();
    $supervisor = app(Supervisor::class);
    $supervisor->tick();
    Process::assertRan($this->isTeardown(...));

    App::shouldReceive('quit')->once();
    app(Operations::class)->finish(OperationKey::teardown(), true, new Message('All projects stopped'));
    $supervisor->tick();

    $supervisor->shutdown();
    Process::assertRanTimes($this->isTeardown(...), 1);
});

test('a failed teardown keeps the app open and says why', function () {
    requestQuit();
    $supervisor = app(Supervisor::class);
    $supervisor->tick();
    App::shouldReceive('quit')->never();
    expectNotification('No se pudo detener todo. Revisa el error en Ajustes → Mantenimiento.');

    app(Operations::class)->finish(OperationKey::teardown(), false, new Message('Could not stop shop.'));
    $supervisor->tick();

    expect(app(Paths::class)->quitRequest())->not->toBeFile();
});

test('a teardown that takes too long keeps the app open', function () {
    requestQuit();
    $supervisor = app(Supervisor::class);
    $supervisor->tick();
    $this->startOperation(OperationKey::teardown(), OperationLabel::StoppingEverything);
    App::shouldReceive('quit')->never();
    expectNotification('Detener todo está tardando demasiado. Vuelve a salir desde la barra de menús.');

    $this->travel(181)->seconds();
    $supervisor->tick();

    expect(app(Paths::class)->quitRequest())->not->toBeFile();
});

test('the supervisor starts the watchdog on the process that serves the app api', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.api_url' => 'http://127.0.0.1:4000/api/']);
    $this->host->shouldReceive('listenerOf')->with(4000)->andReturn(24817);

    expect(app(Supervisor::class)->guard())->toBeTrue();

    Process::assertRan(fn (PendingProcess $process) => str_ends_with(implode(' ', (array) $process->command), 'dockyard:watchdog 24817'));
});

test('the watchdog log keeps only its latest lines when the watchdog starts', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.api_url' => 'http://127.0.0.1:4000/api/']);
    $this->host->shouldReceive('listenerOf')->with(4000)->andReturn(24817);
    $log = app(Paths::class)->log('watchdog');
    File::ensureDirectoryExists(dirname($log));
    file_put_contents($log, str_repeat("[old] Watching the app.\n", 20_000)."[last] Watching the app.\n");

    app(Supervisor::class)->guard();

    expect(filesize($log))->toBeLessThanOrEqual(AppWatchdog::LOG_BYTES)
        ->and(file_get_contents($log))->toStartWith('[old] Watching the app.')
        ->toEndWith("[last] Watching the app.\n");
});

test('no watchdog runs when the app process is unknown', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.api_url' => 'http://127.0.0.1:4000/api/']);
    $this->host->shouldReceive('listenerOf')->with(4000)->andReturnNull();

    expect(app(Supervisor::class)->guard())->toBeFalse();

    Process::assertDidntRun(isWatchdog(...));
});

test('the supervisor starts the watchdog once, however often it guards the app', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.api_url' => 'http://127.0.0.1:4000/api/']);
    $this->host->shouldReceive('listenerOf')->with(4000)->andReturn(24817);
    $supervisor = app(Supervisor::class);

    expect($supervisor->guard())->toBeTrue()
        ->and($supervisor->guard())->toBeTrue();

    Process::assertRanTimes(isWatchdog(...), 1);
});

test('a supervisor started again leaves the app to the watchdog that already watches it', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.api_url' => 'http://127.0.0.1:4000/api/']);
    $this->host->shouldReceive('listenerOf')->with(4000)->andReturn(24817);
    $watching = FileLock::acquire(app(Paths::class)->watchdogLock());
    $watching->write('24817');

    expect(app(Supervisor::class)->guard())->toBeTrue();

    Process::assertDidntRun(isWatchdog(...));
});

test('the app process is looked up again when it is not found at first', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.api_url' => 'http://127.0.0.1:4000/api/']);
    $this->host->shouldReceive('listenerOf')->with(4000)->andReturn(null, 24817);
    $supervisor = app(Supervisor::class);
    expect($supervisor->guard())->toBeFalse();

    expect($supervisor->guard())->toBeTrue();

    Process::assertRanTimes(isWatchdog(...), 1);
});

test('no watchdog runs outside the app', function () {
    config(['nativephp-internal.running' => false]);

    expect(app(Supervisor::class)->guard())->toBeFalse();

    Process::assertDidntRun(isWatchdog(...));
});

test('the app counts as running while its process lives, even if a native dialog stops it from answering', function () {
    $this->insideNativeApp();
    config(['nativephp-internal.api_url' => 'http://127.0.0.1:4567/api/']);
    $this->host->shouldReceive('listenerOf')->with(4567)->andReturn(24817);
    $this->host->shouldReceive('isRunning')->with(24817)->andReturn(true, false);
    $supervisor = app(Supervisor::class);
    $supervisor->guard();
    expect($supervisor->appIsRunning())->toBeTrue();

    expect($supervisor->appIsRunning())->toBeFalse();
});

test('quitting leaves projects running when teardown on quit is off', function () {
    app(Settings::class)->update(['teardown_on_quit' => false]);
    $supervisor = app(Supervisor::class);

    $supervisor->shutdown();

    $this->assertOperationNotLaunched(OperationKey::teardown());
});

function requestQuit(): void
{
    JsonFile::write(app(Paths::class)->quitRequest(), ['requested_at' => now()->toIso8601String()]);
}

function isWatchdog(PendingProcess $process): bool
{
    return str_contains(implode(' ', (array) $process->command), 'dockyard:watchdog');
}

function isThumbnailRun(PendingProcess $process): bool
{
    return test()->isOperationLaunch($process, OperationKey::thumbnails(), ['dockyard:snapshot', '--all', '--stale']);
}

function expectNotification(string $message): void
{
    MenuBar::shouldReceive('label')->once()->with('');
    Notification::shouldReceive('title')->once()->with('Dockyard sigue abierto')->andReturnSelf();
    Notification::shouldReceive('message')->once()->with($message)->andReturnSelf();
    Notification::shouldReceive('show')->once();
}

describe('when the dockyard machine drops', function () {
    beforeEach(function () {
        $this->useDockyardMachine();
        $this->publishDockerStatus(['shop' => ['web' => 'running']]);
    });

    test('it starts it again once per drop', function () {
        $supervisor = app(Supervisor::class);
        $supervisor->tick();

        $this->publishDockerStatus(available: false);
        $supervisor->tick();
        $supervisor->tick();

        Process::assertRanTimes(isRecovery(...), 1);
        expect(app(Operations::class)->state(OperationKey::runtime())->label)->toBe(OperationLabel::RecoveringMachine)
            ->and(app(SharedDockerStatus::class)->lastRunning())->toBe(['shop']);
    });

    test('it tries again after docker answered and dropped once more', function () {
        $supervisor = app(Supervisor::class);
        $supervisor->tick();
        $this->publishDockerStatus(available: false);
        $supervisor->tick();
        app(Operations::class)->finish(OperationKey::runtime(), false);

        $this->publishDockerStatus(['shop' => ['web' => 'running']]);
        $supervisor->tick();
        $this->publishDockerStatus(available: false);
        $supervisor->tick();

        Process::assertRanTimes(isRecovery(...), 2);
    });

    test('nothing starts when docker was already down when the app opened', function () {
        $this->publishDockerStatus(available: false);

        app(Supervisor::class)->tick();

        $this->assertOperationNotLaunched(OperationKey::runtime());
    });

    test('nothing starts with your own docker, or while quitting', function (Closure $arrange) {
        $supervisor = app(Supervisor::class);
        $supervisor->tick();
        $arrange($supervisor);

        $this->publishDockerStatus(available: false);
        $supervisor->tick();

        $this->assertOperationNotLaunched(OperationKey::runtime());
    })->with([
        'your own docker' => [fn () => app(Settings::class)->forgetMachine()],
        'a teardown' => [fn () => test()->startOperation(OperationKey::teardown())],
        'a requested quit' => [function (Supervisor $supervisor) {
            requestQuit();
            $supervisor->tick();
            App::shouldReceive('quit')->once();
            app(Operations::class)->finish(OperationKey::teardown(), true, new Message('All projects stopped'));
            $supervisor->tick();
        }],
    ]);
});

function isRecovery(PendingProcess $process): bool
{
    return test()->isOperationLaunch($process, OperationKey::runtime(), ['dockyard:runtime', 'recover']);
}
