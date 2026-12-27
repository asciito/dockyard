<?php

test('resume starts the project without the services the user stopped', function () {
    $this->fakeDocker(['dockyard' => ['caddy' => 'running']]);
    $this->linked('shop', https: false)->services()->where('name', 'db')->update(['stopped_by_user' => true]);

    $this->artisan('dockyard:resume', ['slug' => 'shop', '--operation' => 'project:shop'])
        ->expectsOutputToContain('Leaving db stopped, as you left it.')
        ->assertSuccessful();

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans', '--scale', 'db=0']);
});
