<?php

use App\Desktop\Supervisor;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
});

test('a tick that fails is reported and the supervisor keeps going', function () {
    mockSupervisor();
    Exceptions::fake();
    $this->supervisor->shouldReceive('appIsRunning')->andReturn(true, true, false);
    $this->supervisor->shouldReceive('tick')->twice()->andThrow(new RuntimeException('The tick failed.'));
    $this->supervisor->shouldReceive('stop')->once();

    $this->artisan('dockyard:supervise', ['--tick' => 2000])->assertSuccessful();

    Exceptions::assertReported(RuntimeException::class);
});

test('the supervisor stops its work even when it ends on an error', function () {
    mockSupervisor();
    $this->supervisor->shouldReceive('appIsRunning')->andThrow(new RuntimeException('The check failed.'));
    $this->supervisor->shouldReceive('stop')->once();

    expect(fn () => $this->artisan('dockyard:supervise', ['--tick' => 2000])->run())->toThrow(RuntimeException::class);
});

test('the app process is looked up once per check until it is found', function () {
    $this->fakeDocker(results: $this->operationLaunches());
    $this->insideNativeApp();
    config(['nativephp-internal.api_url' => 'http://127.0.0.1:4000/api/']);
    $this->host->shouldReceive('listenerOf')->with(4000)->times(4)->andReturn(null, null, null, 24817);
    $this->host->shouldReceive('isRunning')->with(24817)->andReturn(false);

    $this->artisan('dockyard:supervise', ['--tick' => 2000])
        ->expectsOutputToContain('Found the app\'s process')
        ->assertSuccessful();

    Sleep::assertSleptTimes(3);
    Process::assertRan(fn (PendingProcess $process) => str_ends_with(implode(' ', (array) $process->command), 'dockyard:watchdog 24817'));
});

function mockSupervisor(): void
{
    test()->supervisor = test()->mock(Supervisor::class);
    test()->supervisor->shouldReceive('guard')->andReturn(true);
}
