<?php

use App\Dockyard\Support\Paths;

beforeEach(function () {
    $this->fakeDocker();
});

test('compose runs any compose command with the project file and the dockyard override', function () {
    $path = $this->linked('shop')->path;

    $this->artisan('dockyard:compose', ['args' => ['logs', '-f', 'web'], '--cwd' => $path, '--no-tty' => true])
        ->assertExitCode(0);

    $this->assertComposeRan('shop', ['logs', '-f', 'web'], files: [$path.'/compose.yaml', app(Paths::class)->override('shop')]);
});

test('compose refuses a folder that only shares the name of a project', function () {
    $this->linked('shop');

    $this->artisan('dockyard:compose', ['args' => ['ps'], '--cwd' => $this->projectFolder('elsewhere/shop'), '--no-tty' => true])
        ->expectsOutputToContain('not a Dockyard project')
        ->assertFailed();

    $this->assertComposeDidntRun('shop');
});
