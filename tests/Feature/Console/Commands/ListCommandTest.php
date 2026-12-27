<?php

use App\Models\Project;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker();
});

test('list prints the projects as json', function () {
    $path = $this->linked('shop', https: false)->path;

    $this->artisan('dockyard:list', ['--json' => true])
        ->expectsOutputToContain(json_encode([[
            'slug' => 'shop',
            'url' => 'http://shop.localhost',
            'stack' => 'Unknown',
            'state' => 'stopped',
            'path' => $path,
            'start_on_launch' => false,
        ]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES))
        ->assertSuccessful();
});

test('list shows the state as unknown when docker does not answer', function () {
    Project::factory()->create(['slug' => 'shop']);
    $this->fakeDocker(results: ["*'ps' '-a'*" => Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1)]);

    $this->artisan('dockyard:list', ['--json' => true])
        ->expectsOutputToContain('"state": "unknown"')
        ->assertSuccessful();
});

test('list without projects says how to add one', function () {
    $this->artisan('dockyard:list')
        ->expectsOutputToContain('No projects registered yet.')
        ->assertSuccessful();
});

test('list says next to the state how many services the user stopped', function () {
    $this->fakeDocker(['shop' => ['web' => 'running', 'db' => 'exited']]);
    $this->linked('shop', https: false)->services()->where('name', 'db')->update(['stopped_by_user' => true]);

    $this->artisan('dockyard:list')
        ->expectsOutputToContain('running (1 stopped by you)')
        ->assertSuccessful();
});

test('list says next to the state how many services keep restarting', function () {
    $this->fakeDocker(['shop' => ['web' => 'restarting', 'db' => 'exited']]);
    $this->linked('shop', https: false)->services()->where('name', 'db')->update(['stopped_by_user' => true]);

    $this->artisan('dockyard:list')
        ->expectsOutputToContain('partial (1 restarting, 1 stopped by you)')
        ->assertSuccessful();
});
