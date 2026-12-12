<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
});

test('teardown downs only registered running projects and the router', function () {
    $this->linked('api');
    $this->linked('web');
    $this->fakeDocker(containers: ['api' => ['web' => 'running'], 'other' => ['web' => 'running']]);

    $results = app(Dockyard::class)->teardown();

    expect($results)->toBe(['api' => true]);
    $this->assertComposeRan('api', ['down', '--remove-orphans', '--timeout', '5']);
    $this->assertComposeRan('dockyard', ['down', '--remove-orphans', '--timeout', '3']);
    $this->assertComposeDidntRun('web');
    $this->assertComposeDidntRun('other');

    $touches = fn (string $verb, string $container) => fn (PendingProcess $process) => in_array($verb, (array) $process->command, true)
        && in_array($container, (array) $process->command, true);

    Process::assertRan($touches('stop', '1'));
    Process::assertRan($touches('rm', '1'));
    Process::assertDidntRun($touches('stop', '2'));
    Process::assertDidntRun($touches('rm', '2'));
});

test('teardown keeps stopping the other projects and the router when one of them times out', function () {
    $this->linked('api');
    $this->linked('shop');
    $this->linked('web');
    $this->fakeDocker(
        containers: ['api' => ['web' => 'running'], 'shop' => ['web' => 'running'], 'web' => ['web' => 'running']],
        results: [$this->dockerCommand("'stop' '--timeout' '5' '2'") => $this->timesOutWhileWaiting()],
    );

    $results = app(Dockyard::class)->teardown();

    expect($results)->toEqual(['api' => true, 'shop' => false, 'web' => true]);
    $this->assertComposeRan('api', ['down', '--remove-orphans', '--timeout', '5']);
    $this->assertComposeRan('web', ['down', '--remove-orphans', '--timeout', '5']);
    $this->assertComposeDidntRun('shop');
    $this->assertComposeRan('dockyard', ['down', '--remove-orphans', '--timeout', '3']);
});

test('teardown cancels a launch still waiting for docker, also when docker does not answer', function () {
    $this->fakeDocker(results: ["*'version' '--format'*" => Process::result(exitCode: 1)]);
    $this->cancellableOperation(OperationKey::launch(), OperationLabel::StartingDockyard);

    expect(app(Dockyard::class)->teardown())->toBe([])
        ->and(app(Operations::class)->state(OperationKey::launch())->cancelled)->toBeTrue();
});

test('teardown leaves alone a launch that already ended', function () {
    $this->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);
    app(Operations::class)->finish(OperationKey::launch(), true);
    $this->host->shouldReceive('terminate')->never();
    $this->fakeDocker();

    app(Dockyard::class)->teardown();

    expect(app(Operations::class)->state(OperationKey::launch())->successful)->toBeTrue();
});
