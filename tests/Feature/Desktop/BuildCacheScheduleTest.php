<?php

use App\Desktop\Supervision\BuildCacheSchedule;
use App\Dockyard\Dockyard;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Whether the process deletes the build cache unused for a week, in the
 * engine's own builder.
 */
function isBuildCacheCleaning(PendingProcess $process): bool
{
    return array_slice((array) $process->command, 1) === ['buildx', 'prune', '--builder', 'default', '--force', '--filter', 'until=168h'];
}

beforeEach(function () {
    $this->freezeTime();
    $this->fakeDocker();
});

test('the build cache of the dockyard machine is cleaned ten minutes after opening and then once a day', function () {
    $this->useDockyardMachine();
    $this->publishDockerStatus();
    $schedule = app(BuildCacheSchedule::class);
    $schedule->tick();
    $this->travel(9)->minutes();
    $schedule->tick();
    Process::assertDidntRun(isBuildCacheCleaning(...));

    $this->travel(1)->minutes();
    $schedule->tick();
    $schedule->tick();
    Process::assertRanTimes(isBuildCacheCleaning(...), 1);

    $this->travel(24)->hours();
    $schedule->tick();
    Process::assertRanTimes(isBuildCacheCleaning(...), 2);
});

test('the build cache of the user\'s docker is never touched', function () {
    $this->publishDockerStatus();
    $schedule = app(BuildCacheSchedule::class);
    $schedule->tick();

    $this->travel(2)->days();
    $schedule->tick();

    Process::assertDidntRun(isBuildCacheCleaning(...));
});

test('while docker does not answer the cleaning waits for it', function () {
    $this->useDockyardMachine();
    $this->publishDockerStatus(available: false);
    $schedule = app(BuildCacheSchedule::class);
    $schedule->tick();
    $this->travel(10)->minutes();
    $schedule->tick();
    Process::assertDidntRun(isBuildCacheCleaning(...));

    $this->publishDockerStatus();
    $schedule->tick();

    Process::assertRanTimes(isBuildCacheCleaning(...), 1);
});

test('a cleaning that fails is written to the log and tried again the next day', function () {
    $log = Log::spy();
    $this->useDockyardMachine();
    $this->publishDockerStatus();
    $this->fakeDocker(results: ["*'buildx' 'prune'*" => Process::result(errorOutput: 'unknown flag', exitCode: 1)]);
    $schedule = app(BuildCacheSchedule::class);
    $schedule->tick();
    $this->travel(10)->minutes();
    $schedule->tick();
    $schedule->tick();

    $log->shouldHaveReceived('warning')->once()->with('The build cache of the Dockyard machine could not be cleaned.', ['error' => 'unknown flag']);
    $this->travel(24)->hours();
    $schedule->tick();
    Process::assertRanTimes(isBuildCacheCleaning(...), 2);
});

test('letting go of the schedule ends the cleaning under way', function () {
    $cleaning = Mockery::mock(InvokedProcess::class);
    $cleaning->allows('running')->andReturnTrue();
    $cleaning->expects('signal')->with(15)->andReturnSelf();
    $dockyard = $this->mock(Dockyard::class);
    $dockyard->allows('publishedDockerAvailability')->andReturnTrue();
    $dockyard->expects('startCleaningBuildCache')->andReturn($cleaning);
    $schedule = app(BuildCacheSchedule::class);
    $schedule->tick();
    $this->travel(10)->minutes();
    $schedule->tick();
    $schedule->tick();

    $schedule->stop();
});
