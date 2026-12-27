<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\ServiceSource;
use App\Models\Project;

beforeEach(function () {
    $this->fakeDocker();
    app(Dockyard::class)->link($this->projectFolder('shop', [
        'compose.yaml' => "services:\n  app:\n    image: php\n    expose: ['8080']\n  panel:\n    image: adminer\n    expose: ['9000']\n",
    ]), https: false);
});

test('service list shows how each service is routed', function () {
    $this->artisan('dockyard:service', ['slug' => 'shop'])
        ->expectsTable(['Service', 'Address', 'Port', 'Vite', 'Source'], [
            ['app', 'shop.localhost', 8080, '', 'detected'],
            ['panel', '—', 9000, '', 'detected'],
        ])
        ->assertSuccessful();
});

test('service set gives a service a subdomain', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--host' => 'admin'])->assertSuccessful();

    $panel = Project::findBySlugOrFail('shop')->services()->where('name', 'panel')->first();
    expect($panel->host)->toBe('admin')
        ->and($panel->source)->toBe(ServiceSource::User);
});

test('service set keeps what is not given', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--host' => 'admin'])->assertSuccessful();
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--vite' => true])->assertSuccessful();

    $panel = Project::findBySlugOrFail('shop')->services()->where('name', 'panel')->first();
    expect($panel->host)->toBe('admin')
        ->and($panel->is_vite)->toBeTrue();
});

test('service set with an empty host removes the subdomain', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--host' => 'admin'])->assertSuccessful();
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--host' => ''])->assertSuccessful();

    expect(Project::findBySlugOrFail('shop')->services()->where('name', 'panel')->value('host'))->toBeNull();
});

test('service set refuses a call with nothing to change', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop'])
        ->expectsOutputToContain('Nothing to change')
        ->assertFailed();
});

test('service reset lets the compose file decide again', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--host' => 'admin'])->assertSuccessful();

    $this->artisan('dockyard:service', ['action' => 'reset', 'service' => 'panel', 'slug' => 'shop'])->assertSuccessful();

    expect(Project::findBySlugOrFail('shop')->services()->where('name', 'panel')->value('source'))->toBe(ServiceSource::Detected);
});

test('service refuses an unknown action', function () {
    $this->artisan('dockyard:service', ['action' => 'nope', 'slug' => 'shop'])
        ->expectsOutputToContain('Unknown action. Use list, start, stop, restart, set or reset.')
        ->assertFailed();
});

test('the unknown action reason reads in Spanish without an English connector', function () {
    $this->artisan('dockyard:service', ['action' => 'nope', 'slug' => 'shop', '--operation' => 'project:shop'])->assertFailed();

    app()->setLocale('es');

    expect(app(Operations::class)->state(OperationKey::project('shop'))->message?->localized())
        ->toBe('Acción desconocida. Usa list, start, stop, restart, set o reset.');
});

test('service set moves a host port or stops publishing it', function () {
    app(Dockyard::class)->link($this->projectFolder('blog', [
        'compose.yaml' => "services:\n  db:\n    image: mysql\n    ports: ['3306:3306', '33060:33060']\n",
    ]), https: false);

    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'db', 'slug' => 'blog', '--publish' => ['3306:3307'], '--unpublish' => ['33060']])->assertSuccessful();

    expect(Project::findBySlugOrFail('blog')->services()->where('name', 'db')->value('published_ports'))->toBe(['3306' => 3307, '33060' => null]);
});

test('service set refuses a --publish that is not a pair of ports', function (string $publish) {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--publish' => [$publish]])
        ->expectsOutputToContain('Write --publish as <port>:<new port>')
        ->assertFailed();
})->with([
    'a single port' => ['3307'],
    'a trailing line break' => ["3306:3307\n"],
]);

test('service list shows the host ports that clash and how to free them', function () {
    $compose = "services:\n  db:\n    image: mysql\n    ports: ['3306:3306']\n";
    app(Dockyard::class)->link($this->projectFolder('blog', ['compose.yaml' => $compose]), https: false);
    app(Dockyard::class)->link($this->projectFolder('wiki', ['compose.yaml' => $compose]), https: false);

    $this->artisan('dockyard:service', ['slug' => 'wiki'])
        ->expectsOutputToContain('dockyard service set db --publish=3306:3307')
        ->assertSuccessful();
});

test('service set with the options the app passes saves the port and the host', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--host' => 'admin', '--port' => '9001', '--no-vite' => true, '--operation' => 'project:shop'])
        ->assertSuccessful();

    $panel = Project::findBySlugOrFail('shop')->services()->where('name', 'panel')->first();
    expect($panel->host)->toBe('admin')
        ->and($panel->port)->toBe(9001)
        ->and($panel->is_vite)->toBeFalse()
        ->and($panel->source)->toBe(ServiceSource::User);
});

test('service set --no-vite turns off a vite server that was chosen', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--vite' => true])->assertSuccessful();
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--no-vite' => true])->assertSuccessful();

    expect(Project::findBySlugOrFail('shop')->services()->where('name', 'panel')->value('is_vite'))->toBeFalse();
});

test('service set --web points the domain of the project at the service', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--web' => true, '--host' => '', '--no-vite' => true])->assertSuccessful();

    $services = Project::findBySlugOrFail('shop')->services()->get()->keyBy('name');
    expect($services['panel']->is_web)->toBeTrue()
        ->and($services['app']->is_web)->toBeFalse();
});

test('service set refuses a port out of range', function () {
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', '--port' => '70000'])
        ->expectsOutputToContain('The port must be between 1 and 65535.')
        ->assertFailed();
});

test('service set checks its options before waiting on a project the app is working on', function (array $options, string $refusal) {
    $this->startOperation(OperationKey::project('shop'), OperationLabel::ApplyingChanges);

    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'panel', 'slug' => 'shop', ...$options])
        ->expectsOutputToContain($refusal)
        ->assertFailed();
})->with([
    'a port that is not a number' => [['--port' => 'http'], 'The port must be between 1 and 65535.'],
    'a --publish that is not a pair of ports' => [['--publish' => ['3307']], 'Write --publish as <port>:<new port>'],
    'nothing to change' => [[], 'Nothing to change'],
]);

test('service set refuses a published port out of range and changes nothing', function (array $options) {
    app(Dockyard::class)->link($this->projectFolder('blog', [
        'compose.yaml' => "services:\n  db:\n    image: mysql\n    ports: ['3306:3306']\n",
    ]), https: false);

    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'db', 'slug' => 'blog', ...$options])
        ->expectsOutputToContain('The port must be between 1 and 65535.')
        ->assertFailed();

    expect(Project::findBySlugOrFail('blog')->services()->where('name', 'db')->value('published_ports'))->toBeNull();
})->with([
    'a new port out of range' => [['--publish' => ['3306:70000']]],
    'a zero port to unpublish after a valid move' => [['--publish' => ['3306:3307'], '--unpublish' => ['0']]],
]);

test('service set changes nothing when one of its changes is refused', function (array $options, string $refusal) {
    app(Dockyard::class)->link($this->projectFolder('blog', [
        'compose.yaml' => "services:\n  db:\n    image: mysql\n    ports: ['3306:3306']\n  web:\n    image: nginx\n    expose: ['80']\n  admin:\n    image: nginx\n    expose: ['80']\n",
    ]), https: false);
    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'admin', 'slug' => 'blog', '--host' => 'admin'])->assertSuccessful();

    $this->artisan('dockyard:service', ['action' => 'set', 'service' => 'db', 'slug' => 'blog', '--publish' => ['3306:3307'], ...$options])
        ->expectsOutputToContain($refusal)
        ->assertFailed();

    expect(Project::findBySlugOrFail('blog')->services()->where('name', 'db')->value('published_ports'))->toBeNull();
})->with([
    'another port it does not publish' => [['--publish' => ['3306:3307', '9999:9998']], 'does not publish the port 9999'],
    'a subdomain another service uses' => [['--host' => 'admin'], 'already uses the subdomain admin'],
]);

test('service starts, stops or restarts one service of the project', function (string $action, array $compose, string $summary) {
    $this->fakeDocker(['dockyard' => ['caddy' => 'running'], 'shop' => ['app' => 'running', 'panel' => 'running']]);

    $this->artisan('dockyard:service', ['action' => $action, 'service' => 'panel', 'slug' => 'shop', '--operation' => 'project:shop'])->assertSuccessful();

    $this->assertComposeRan('shop', $compose);
    expect(app(Operations::class)->state(OperationKey::project('shop'))->message?->english())->toBe($summary);
})->with([
    'start' => ['start', ['up', '-d', 'panel'], 'panel of shop started'],
    'stop' => ['stop', ['stop', 'panel'], 'panel of shop stopped'],
    'restart' => ['restart', ['up', '-d', '--force-recreate', 'panel'], 'panel of shop restarted'],
]);

test('service does not touch a project the app is working on', function (string $action) {
    $this->startOperation(OperationKey::project('shop'));

    $this->artisan('dockyard:service', ['action' => $action, 'service' => 'panel', 'slug' => 'shop'])
        ->expectsOutputToContain('Dockyard is already working on shop. Try again when it finishes.')
        ->assertFailed();

    $this->assertComposeDidntRun('shop');
})->with(['start', 'stop', 'restart']);

test('service asks for the service it acts on, naming the action', function (string $action) {
    $this->artisan('dockyard:service', ['action' => $action, 'slug' => 'shop'])
        ->expectsOutputToContain("Name the service: `dockyard service {$action} <service>`.")
        ->assertFailed();
})->with(['start', 'stop', 'restart', 'set', 'reset']);

test('service list says which services the user stopped', function () {
    $this->fakeDocker(['shop' => ['app' => 'running', 'panel' => 'exited']]);
    app(Dockyard::class)->stopService('shop', 'panel');

    $this->artisan('dockyard:service', ['slug' => 'shop'])->expectsOutputToContain('stopped by you')->assertSuccessful();
    $this->artisan('dockyard:service', ['slug' => 'shop', '--json' => true])->expectsOutputToContain('"stopped_by_you": true')->assertSuccessful();
});
