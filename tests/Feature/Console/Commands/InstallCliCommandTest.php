<?php

use App\Dockyard\Cli\CliScript;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;

test('install cli prints the script without installing it', function () {
    $this->host->shouldReceive('installCli')->never();

    $this->artisan('dockyard:install-cli', ['--print' => true])
        ->expectsOutputToContain(CliScript::forThisApp(config('dockyard.home')))
        ->assertSuccessful();
});

test('install cli installs the script at the configured path', function () {
    $this->host->shouldReceive('installCli')->once()->with(config('dockyard.cli_path'), CliScript::forThisApp(config('dockyard.home')));

    $this->artisan('dockyard:install-cli')->assertSuccessful();
});

test('install cli installs the script at the given path', function () {
    $this->host->shouldReceive('installCli')->once()->with('/opt/bin/dockyard', Mockery::type('string'));

    $this->artisan('dockyard:install-cli', ['--path' => '/opt/bin/dockyard'])
        ->expectsOutputToContain('Installed /opt/bin/dockyard.')
        ->assertSuccessful();
});

test('install cli reports its outcome to the operation', function () {
    $this->host->shouldReceive('installCli')->once()->andThrow(new DockyardException('The administrator password dialog was cancelled.'));

    $this->artisan('dockyard:install-cli', ['--operation' => 'cli'])->assertFailed();

    $operation = app(Operations::class)->state(OperationKey::cli());

    expect($operation)
        ->successful->toBeFalse();
    expect($operation->message?->english())->toBe('The administrator password dialog was cancelled.');
});
