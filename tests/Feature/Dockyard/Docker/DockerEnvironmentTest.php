<?php

use App\Dockyard\Docker\Docker;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/*
 * The docker command gets only the variables it needs, never the environment
 * of the app.
 */

beforeEach(function () {
    $this->setHostEnvironment([
        'NATIVEPHP_SECRET' => 'launch-secret',
        'APP_KEY' => 'base64:dockyard',
        'DB_PASSWORD' => 'dockyard',
        'DOCKER_HOST' => 'unix:///Users/jane/.colima/docker.sock',
        'SSH_AUTH_SOCK' => '/private/tmp/agent.sock',
        'LC_ALL' => 'es_MX.UTF-8',
    ]);
});

test('the app environment does not reach docker', function () {
    $env = app(Docker::class)->env();

    expect($env)->toMatchArray(['NATIVEPHP_SECRET' => false, 'APP_KEY' => false, 'DB_PASSWORD' => false]);
});

test('variables from the env file of the app do not reach docker', function () {
    $_ENV['TORCHLIGHT_TOKEN'] = 'dockyard';
    $this->beforeApplicationDestroyed(function () {
        unset($_ENV['TORCHLIGHT_TOKEN']);
    });

    expect(app(Docker::class)->env())->toMatchArray(['TORCHLIGHT_TOKEN' => false]);
});

test('docker keeps what it needs to reach the engine', function () {
    $env = app(Docker::class)->env();

    foreach (['DOCKER_HOST', 'SSH_AUTH_SOCK', 'LC_ALL', 'PATH', 'HOME'] as $name) {
        expect($env[$name] ?? null)->not->toBeFalse();
    }
    expect($env['PATH'])->toContain('/usr/bin');
});

test('compose runs with the clean environment', function () {
    $this->fakeDocker();

    app(Docker::class)->compose('shop', null, ['up', '-d']);

    Process::assertRan(fn (PendingProcess $process) => ($process->environment['NATIVEPHP_SECRET'] ?? null) === false
        && ($process->environment['APP_KEY'] ?? null) === false);
});
