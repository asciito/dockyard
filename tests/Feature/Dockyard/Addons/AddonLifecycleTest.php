<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
});

test('creating a web console reloads the running router', function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);

    app(Dockyard::class)->createAddon(AddonType::Mailpit);

    $this->assertCaddyReloaded(1);
});

test('creating an add on without a web console leaves the router alone', function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);

    app(Dockyard::class)->createAddon(AddonType::Redis);

    $this->assertCaddyReloaded(0);
});

test('removing a web console reloads the running router', function () {
    app(Dockyard::class)->createAddon(AddonType::Mailpit);
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);

    app(Dockyard::class)->removeAddon('mailpit');

    $this->assertCaddyReloaded(1);
});

test('teardown stops only the add ons that are running', function () {
    $dockyard = app(Dockyard::class);
    $dockyard->createAddon(AddonType::Redis);
    $dockyard->createAddon(AddonType::Postgres);
    $this->fakeDocker(containers: ['dockyard-addon-redis' => ['redis' => 'running']]);

    expect($dockyard->teardown())->toBe(['dockyard-addon-redis' => true]);

    $this->assertComposeDidntRun('dockyard-addon-postgres');
});

test('removing an add on keeps its data', function () {
    app(Dockyard::class)->createAddon(AddonType::Redis);

    app(Dockyard::class)->removeAddon('redis');

    $this->assertComposeRan('dockyard-addon-redis', ['down', '--remove-orphans', '--timeout', '5']);
    expect(app(Dockyard::class)->addon('redis'))->toBeNull();
});

test('removing an add on with purge deletes its data', function () {
    app(Dockyard::class)->createAddon(AddonType::Postgres);

    app(Dockyard::class)->purgeAddon('postgres');

    $this->assertComposeRan('dockyard-addon-postgres', ['down', '--remove-orphans', '--timeout', '5', '--volumes']);
    expect(app(Dockyard::class)->addon('postgres'))->toBeNull();
});

test('removing an add on leaves nothing of its operations', function (string $removal) {
    app(Dockyard::class)->createAddon(AddonType::Redis);
    $paths = app(Paths::class);
    $paths->ensure();
    file_put_contents($paths->operation('addon.redis'), '{}');
    file_put_contents($paths->log('addon.redis'), 'started');

    app(Dockyard::class)->{$removal}('redis');

    expect($paths->operation('addon.redis'))->not->toBeFile()
        ->and($paths->log('addon.redis'))->not->toBeFile();
})->with(['removeAddon', 'purgeAddon']);

test('a compose failure shows the reason compose gives on its standard output', function (string $action, string $command, string $what) {
    app(Dockyard::class)->createAddon(AddonType::Redis);
    $this->fakeDocker(results: [
        $this->dockerCommand("*{$command}*") => Process::result(output: 'Bind for 127.0.0.1:6379 failed: port is already allocated', exitCode: 1),
    ]);

    expect(fn () => app(Dockyard::class)->{$action}('redis'))
        ->toThrow(DockyardException::class, "{$what}:\nBind for 127.0.0.1:6379 failed: port is already allocated");
})->with([
    'start' => ['startAddon', "'up'", 'redis could not be started'],
    'stop' => ['stopAddon', "'down'", 'redis could not be stopped'],
    'reset' => ['resetAddon', "'--volumes'", 'The data of redis could not be removed'],
    'remove' => ['removeAddon', "'down'", 'redis could not be removed'],
]);
