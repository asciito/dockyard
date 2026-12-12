<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Router\Router;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

test('teardown operation fails when a project does not stop', function () {
    $this->fakeDocker(
        containers: ['api' => ['web' => 'running']],
        results: ["*'-p' 'api' 'down'*" => Process::result(errorOutput: 'cannot stop', exitCode: 1)],
    );
    $this->linked('api');

    $this->artisan('dockyard:teardown', ['--operation' => 'teardown'])->assertFailed();

    $operation = app(Operations::class)->state(OperationKey::teardown());
    expect($operation->successful)->toBeFalse();
    expect($operation->message?->english())->toBe('Could not stop api. Check the log for details.');
});

test('teardown still stops the router and warns that projects were left running', function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);
    $this->unreadableRegistryDatabase();
    app(Router::class)->writeFiles();

    $this->artisan('dockyard:teardown', ['--operation' => 'teardown'])->assertSuccessful();

    $this->assertComposeRan('dockyard', ['down', '--remove-orphans', '--timeout', '3']);
    expect(app(Operations::class)->state(OperationKey::teardown())->warnings[0]->english())->toContain('could not read its database');
});

test('the teardown never stops the dockyard machine', function () {
    $this->useDockyardMachine();
    $this->fakeDocker();
    $this->linked('shop');
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']]);

    $this->artisan('dockyard:teardown')->assertSuccessful();

    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '5']);
    Process::assertDidntRun(fn (PendingProcess $p) => str_ends_with((string) ((array) $p->command)[0], '/colima'));
});

test('teardown stops nothing while the app is stopping everything', function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);
    $this->startOperation(OperationKey::teardown());

    $this->artisan('dockyard:teardown')
        ->expectsOutputToContain('Dockyard is already working on stopping everything. Try again when it finishes.')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('down', (array) $p->command, true));
});
