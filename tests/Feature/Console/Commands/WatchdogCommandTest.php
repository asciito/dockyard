<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('the watchdog stops everything once the app process exits', function () {
    Sleep::fake();
    $this->host->shouldReceive('isRunning')->with(24817)->andReturn(true, true, false);

    $this->artisan('dockyard:watchdog', ['pid' => 24817])->assertSuccessful();

    Sleep::assertSleptTimes(2);
    Process::assertRan($this->isTeardown(...));
});

test('the watchdog refuses a process that cannot be the app', function () {
    $this->artisan('dockyard:watchdog', ['pid' => 1])->assertFailed();

    $this->assertOperationNotLaunched(OperationKey::teardown());
});

test('the watchdog marks the app it watches while it waits', function () {
    Sleep::fake();
    $this->host->shouldReceive('isRunning')->with(24817)->andReturnUsing(
        fn () => FileLock::holder(app(Paths::class)->watchdogLock()) === '24817',
        fn () => false,
    );

    $this->artisan('dockyard:watchdog', ['pid' => 24817])->assertSuccessful();

    Sleep::assertSleptTimes(1);
    expect(FileLock::isHeld(app(Paths::class)->watchdogLock()))->toBeFalse();
});

test('a second watchdog on the same app leaves it to the first', function () {
    Sleep::fake();
    $watching = FileLock::acquire(app(Paths::class)->watchdogLock());
    $watching->write('24817');
    $this->host->shouldReceive('isRunning')->with(24817)->andReturn(true, false);

    $this->artisan('dockyard:watchdog', ['pid' => 24817])->assertSuccessful();

    $this->assertOperationNotLaunched(OperationKey::teardown());
});
