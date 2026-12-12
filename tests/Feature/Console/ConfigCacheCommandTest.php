<?php

use Illuminate\Support\Facades\File;

// Were the command to cache after all, the cache must not outlive the test:
// every later run in the repo would read it.
afterEach(fn () => File::delete(app()->getCachedConfigPath()));

test('config:cache leaves no configuration cache behind', function () {
    $this->artisan('config:cache')
        ->expectsOutputToContain('Dockyard does not cache its configuration')
        ->assertSuccessful();

    expect(app()->getCachedConfigPath())->not->toBeFile();
});

test('optimize, which NativePHP runs on first launch, does not cache the configuration either', function () {
    $this->artisan('optimize', ['--except' => 'events,routes,views'])->assertSuccessful();

    expect(app()->getCachedConfigPath())->not->toBeFile();
});
