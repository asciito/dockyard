<?php

use App\Dockyard\Dockyard;

beforeEach(function () {
    $this->fakeDocker();
});

test('check reports the stack and upstream of a folder ready to link', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose(), 'composer.json' => '{"require":{"laravel/framework":"^12"}}']);

    $this->artisan('dockyard:check', ['path' => $path])
        ->expectsOutputToContain('Laravel')
        ->expectsOutputToContain('web:80')
        ->expectsOutputToContain('Ready to link.')
        ->assertSuccessful();

    expect(app(Dockyard::class)->project('shop'))->toBeNull();
});

test('check fails for a folder without compose and points to link', function () {
    $path = $this->projectFolder('docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);

    $this->artisan('dockyard:check', ['path' => $path])
        ->expectsOutputToContain('Run `dockyard link` to register this folder with a generated compose file')
        ->assertFailed();
});

test('check fails for a folder without compose that dockyard has no draft for', function () {
    $path = $this->projectFolder('docs', ['index.html' => '<h1>Docs</h1>']);

    $this->artisan('dockyard:check', ['path' => $path])
        ->expectsOutputToContain('Dockyard only generates one for Laravel, WordPress and Vite projects')
        ->doesntExpectOutputToContain('Run `dockyard link`')
        ->assertFailed();
});

test('check rejects a name with nothing usable without a stack trace', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:check', ['path' => $path, '--name' => '!!!'])
        ->expectsOutputToContain('Cannot build a valid project name from [!!!].')
        ->assertFailed();
});

test('check fails for a name that link would refuse', function () {
    $this->linked('shop');
    $path = $this->projectFolder('store', ['compose.yaml' => $this->routableCompose()]);

    $this->artisan('dockyard:check', ['path' => $path, '--name' => 'shop'])
        ->expectsOutputToContain('The name [shop] is already used by')
        ->doesntExpectOutputToContain('Ready to link.')
        ->assertFailed();
});

test('check fails for a folder that does not exist', function () {
    $this->artisan('dockyard:check', ['path' => '/nowhere/shop'])
        ->expectsOutputToContain('The folder [/nowhere/shop] does not exist.')
        ->assertFailed();
});
