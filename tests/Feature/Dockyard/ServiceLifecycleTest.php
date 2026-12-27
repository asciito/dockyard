<?php

use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\RunState;
use App\Dockyard\Support\ServiceChoice;
use App\Models\Project;
use Illuminate\Support\Facades\Process;

/*
 * Starting, stopping and restarting one service of a project, what Dockyard
 * remembers of the ones the user stopped and the project's state with them.
 * The project is `shop`, with `web` and `db`.
 */

const ROUTER_CONTAINERS = ['dockyard' => ['caddy' => 'running']];

beforeEach(function () {
    $this->fakeDocker(ROUTER_CONTAINERS);
    $this->linked('shop', https: false);
});

/**
 * Docker lists $services as the containers of `shop`, by service and state.
 *
 * @param  array<string, string>  $services
 * @param  array<string, mixed>  $results
 */
function shopRuns(array $services, array $results = []): void
{
    test()->fakeDocker([...ROUTER_CONTAINERS, 'shop' => $services], $results);
    app(Docker::class)->forgetCache();
}

/**
 * The services of `shop` marked as stopped by the user.
 *
 * @return list<string>
 */
function stoppedByUser(): array
{
    return Project::findBySlugOrFail('shop')->servicesStoppedByUser()->orderBy('name')->pluck('name')->all();
}

function markStopped(string ...$services): void
{
    Project::findBySlugOrFail('shop')->services()->whereIn('name', $services)->update(['stopped_by_user' => true]);
}

test('stopping a service stops only that one and remembers it', function () {
    shopRuns(['web' => 'running', 'db' => 'running']);

    app(Dockyard::class)->stopService('shop', 'db');

    $this->assertComposeRan('shop', ['stop', 'db'], files: []);
    expect(stoppedByUser())->toBe(['db']);
});

test('a service stops although the compose file is broken', function () {
    shopRuns(['web' => 'running', 'db' => 'running']);
    file_put_contents(Project::findBySlugOrFail('shop')->path.'/compose.yaml', "services: [\n");

    app(Dockyard::class)->stopService('shop', 'db');

    $this->assertComposeRan('shop', ['stop', 'db']);
});

test('a service that compose cannot stop is not remembered as stopped', function () {
    shopRuns(['web' => 'running', 'db' => 'running'], ["*'stop' 'db'*" => Process::result(errorOutput: 'permission denied', exitCode: 1)]);

    expect(fn () => app(Dockyard::class)->stopService('shop', 'db'))->toThrow(DockyardException::class, 'permission denied');

    expect(stoppedByUser())->toBe([]);
});

test('a service without a container is refused instead of stopped', function () {
    shopRuns(['web' => 'running']);

    expect(fn () => app(Dockyard::class)->stopService('shop', 'dbb'))
        ->toThrow(DockyardException::class, 'shop has no container of a service named [dbb].');

    $this->assertComposeDidntRun('shop', 'stop');
});

test('the project state leaves out what the user stopped', function (array $stopped, array $containers, RunState $state, int $noted) {
    markStopped(...$stopped);
    shopRuns($containers);

    $status = app(Dockyard::class)->status(Project::findBySlugOrFail('shop'));

    expect($status->state)->toBe($state)
        ->and($status->stoppedByUserCount())->toBe($noted);
})->with([
    'one service stopped by hand' => [['db'], ['web' => 'running', 'db' => 'exited'], RunState::Running, 1],
    'the web service stopped by hand' => [['web'], ['web' => 'exited', 'db' => 'running'], RunState::Running, 1],
    'stopped outside dockyard' => [[], ['web' => 'running', 'db' => 'exited'], RunState::Partial, 0],
    'one by hand and another outside' => [['db'], ['web' => 'running', 'db' => 'exited', 'queue' => 'exited'], RunState::Partial, 1],
    'by hand but running again' => [['db'], ['web' => 'running', 'db' => 'running'], RunState::Running, 0],
    'by hand and without a container' => [['db'], ['web' => 'running'], RunState::Running, 1],
    'every service stopped by hand' => [['web', 'db'], ['web' => 'exited', 'db' => 'exited'], RunState::Stopped, 0],
]);

test('starting a service goes through the project files and forgets it was stopped', function () {
    markStopped('db');
    shopRuns(['web' => 'running', 'db' => 'exited']);

    app(Dockyard::class)->startService('shop', 'db');

    $path = Project::findBySlugOrFail('shop')->path;
    $this->assertComposeRan('shop', ['up', '-d', 'db'], directory: $path);
    expect(stoppedByUser())->toBe([]);
});

test('starting a service forgets the dependencies compose started and no other', function () {
    markStopped('web', 'db');
    Project::findBySlugOrFail('shop')->services()->create(['name' => 'queue', 'stopped_by_user' => true, 'source' => 'user']);
    file_put_contents(Project::findBySlugOrFail('shop')->path.'/compose.yaml', str_replace("  db:\n", "  queue:\n    image: php\n  db:\n", $this->routableCompose(alias: 'shop')));
    shopRuns(['web' => 'running', 'db' => 'running', 'queue' => 'exited']);

    app(Dockyard::class)->startService('shop', 'web');

    expect(stoppedByUser())->toBe(['queue']);
});

test('restarting a service creates its container again and forgets it was stopped', function () {
    markStopped('db');
    shopRuns(['web' => 'running', 'db' => 'exited']);

    app(Dockyard::class)->restartService('shop', 'db');

    $this->assertComposeRan('shop', ['up', '-d', '--force-recreate', 'db']);
    expect(stoppedByUser())->toBe([]);
});

test('a service that does not start stays as the user left it', function () {
    markStopped('db');
    shopRuns(['web' => 'running', 'db' => 'exited'], ["*'up' '-d' 'db'*" => Process::result(errorOutput: 'port is already allocated', exitCode: 1)]);

    expect(fn () => app(Dockyard::class)->startService('shop', 'db'))->toThrow(DockyardException::class, 'port is already allocated');

    expect(stoppedByUser())->toBe(['db']);
});

test('a service the project does not have is refused before starting anything', function () {
    shopRuns(['web' => 'running']);

    expect(fn () => app(Dockyard::class)->startService('shop', 'dbb'))
        ->toThrow(DockyardException::class, 'The compose file has no service named [dbb].');

    $this->assertComposeDidntRun('shop', 'up');
});

test('starting or restarting the whole project starts every service', function (string $method) {
    markStopped('db');
    shopRuns(['web' => 'running', 'db' => 'exited']);

    app(Dockyard::class)->{$method}('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
    expect(stoppedByUser())->toBe([]);
})->with(['start', 'restart']);

test('a project that starts on its own leaves out what the user stopped', function () {
    markStopped('db');
    shopRuns([]);

    app(Dockyard::class)->resume('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans', '--scale', 'db=0']);
    expect(stoppedByUser())->toBe(['db']);
});

test('a project that starts on its own does not stop a service that runs again', function () {
    markStopped('db');
    shopRuns(['web' => 'exited', 'db' => 'running']);

    app(Dockyard::class)->resume('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
    expect(stoppedByUser())->toBe([]);
});

test('a service marked as stopped that keeps restarting was started since, so the project starts it', function () {
    markStopped('db');
    shopRuns(['web' => 'exited', 'db' => 'restarting']);

    app(Dockyard::class)->resume('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
    expect(stoppedByUser())->toBe([]);
});

test('a project that starts on its own with every service stopped by hand starts them all', function () {
    markStopped('web', 'db');
    shopRuns([]);

    app(Dockyard::class)->resume('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
    expect(stoppedByUser())->toBe([]);
});

test('what the user stopped survives what rewrites the services', function (Closure $change) {
    markStopped('db');

    $change(Project::findBySlugOrFail('shop'));

    expect(stoppedByUser())->toBe(['db']);
})->with([
    'linking the folder again' => fn (Project $project) => app(Dockyard::class)->link($project->path, https: false),
    'a new service in the compose file' => function (Project $project) {
        file_put_contents("{$project->path}/compose.yaml", str_replace("  db:\n", "  queue:\n    image: php\n  db:\n", test()->routableCompose(alias: 'shop')));
        app(Dockyard::class)->sync();
    },
    'configuring the service' => fn (Project $project) => app(Dockyard::class)->configureService('shop', 'db', new ServiceChoice(web: false, host: 'db', port: 5432, vite: false)),
    'resetting the service' => fn (Project $project) => app(Dockyard::class)->resetService('shop', 'db'),
    'a compose file that cannot be read' => function (Project $project) {
        file_put_contents("{$project->path}/compose.yaml", "services: [\n");
        app(Dockyard::class)->sync();
    },
]);

test('resetting a service stopped by hand still forgets its settings', function () {
    app(Dockyard::class)->configureService('shop', 'db', new ServiceChoice(web: false, host: 'db', port: 5432, vite: false));
    markStopped('db');

    app(Dockyard::class)->resetService('shop', 'db');

    $db = Project::findBySlugOrFail('shop')->services()->where('name', 'db')->first();
    expect($db->only(['host', 'port']))->toBe(['host' => null, 'port' => null])
        ->and($db->source->value)->toBe('detected');
});

test('a service that leaves the compose file is not stopped by hand any more', function (bool $configured) {
    if ($configured) {
        app(Dockyard::class)->configureService('shop', 'db', new ServiceChoice(web: false, host: 'db', port: 5432, vite: false));
    }

    markStopped('db');
    file_put_contents(Project::findBySlugOrFail('shop')->path.'/compose.yaml', str_replace("  db:\n    image: postgres\n", '', $this->routableCompose(alias: 'shop')));

    app(Dockyard::class)->sync();

    expect(stoppedByUser())->toBe([]);
})->with(['as the compose file had it' => false, 'with settings of the user' => true]);
