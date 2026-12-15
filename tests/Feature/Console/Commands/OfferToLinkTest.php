<?php

use App\Dockyard\Dockyard;

/*
 * `dockyard up` (and restart, exec, artisan and compose) in a folder with a
 * compose file that is not registered offers to register it first.
 */

beforeEach(function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: $this->certificateTools());
    $this->path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);
});

test('up offers to register the folder, then starts it', function () {
    $this->artisan('dockyard:up', ['--cwd' => $this->path])
        ->expectsOutputToContain('This folder is not a Dockyard project yet.')
        ->expectsConfirmation('Register it as shop.localhost with its compose file?', 'yes')
        ->assertSuccessful();

    expect(app(Dockyard::class)->composeFile(app(Dockyard::class)->project('shop')))->toBe("{$this->path}/compose.yaml");
    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
});

test('declining leaves the folder unregistered', function () {
    $this->artisan('dockyard:up', ['--cwd' => $this->path])
        ->expectsConfirmation('Register it as shop.localhost with its compose file?', 'no')
        ->expectsOutputToContain('No project is registered for the current directory')
        ->assertFailed();

    expect(app(Dockyard::class)->project('shop'))->toBeNull();
});

test('without a terminal it fails as before, without asking', function () {
    $this->artisan('dockyard:up', ['--cwd' => $this->path, '--no-interaction' => true])
        ->doesntExpectOutputToContain('This folder is not a Dockyard project yet.')
        ->expectsOutputToContain('No project is registered for the current directory')
        ->assertFailed();
});

test('with its input piped it fails as before, without asking', function () {
    $this->host->shouldReceive('stdinIsTerminal')->andReturn(false);

    $this->artisan('dockyard:up', ['--cwd' => $this->path])
        ->doesntExpectOutputToContain('This folder is not a Dockyard project yet.')
        ->expectsOutputToContain('No project is registered for the current directory')
        ->assertFailed();

    expect(app(Dockyard::class)->project('shop'))->toBeNull();
});

test('a folder without a compose file is not offered', function () {
    $this->artisan('dockyard:up', ['--cwd' => $this->projectFolder('notes', ['index.html' => ''])])
        ->doesntExpectOutputToContain('This folder is not a Dockyard project yet.')
        ->assertFailed();
});

test('a command that does not start the project does not offer', function () {
    $this->artisan('dockyard:down', ['--cwd' => $this->path])
        ->doesntExpectOutputToContain('This folder is not a Dockyard project yet.')
        ->assertFailed();
});

test('exec offers to register the folder too', function () {
    $this->artisan('dockyard:exec', ['cmd' => ['ls'], '--cwd' => $this->path, '--interactive' => true])
        ->expectsConfirmation('Register it as shop.localhost with its compose file?', 'no')
        ->expectsOutputToContain('This folder is not a Dockyard project')
        ->assertFailed();
});
