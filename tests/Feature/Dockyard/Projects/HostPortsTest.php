<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\ServiceSource;
use App\Models\Project;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;

/*
 * Two projects cannot publish the same port of this Mac at once: Docker
 * refuses to start the second. Dockyard finds the clashes and the user
 * moves the port or stops publishing it, which the override applies
 * without touching the compose file.
 */

beforeEach(function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);
});

function mysqlCompose(): string
{
    return <<<'YAML'
services:
  app:
    image: php
    expose: ["8080"]
  db:
    image: mysql
    ports: ["3306:3306"]
YAML;
}

/**
 * Register a project whose database publishes the host port 3306.
 */
function linkMysqlProject(string $slug): string
{
    $path = test()->projectFolder($slug, ['compose.yaml' => mysqlCompose()]);
    app(Dockyard::class)->link($path, https: false);

    return $path;
}

/**
 * The `ports` of a service in the project's Dockyard override.
 */
function overridePorts(string $slug, string $service): mixed
{
    $override = Yaml::parse((string) file_get_contents(app(Paths::class)->override($slug)), Yaml::PARSE_CUSTOM_TAGS);

    return $override['services'][$service]['ports'] ?? null;
}

test('two projects that publish the same port clash, with a free port proposed', function () {
    linkMysqlProject('blog');
    linkMysqlProject('shop');

    $clashes = app(Dockyard::class)->hostPorts(Project::findBySlugOrFail('shop'))['clashes'];

    expect($clashes)->toBe([[
        'service' => 'db',
        'port' => 3306,
        'published' => 3306,
        'others' => [['name' => 'blog (db)', 'compose_project' => 'blog']],
        'suggestion' => 3307,
    ]]);
});

test('the proposed port skips the ones another project publishes or something listens on', function () {
    linkMysqlProject('blog');
    linkMysqlProject('shop');
    app(Dockyard::class)->choosePublishedPort('blog', 'db', 3306, 3307);
    linkMysqlProject('wiki');
    $this->host->shouldReceive('portInUse')->with(3308)->andReturn(true);

    $clashes = app(Dockyard::class)->hostPorts(Project::findBySlugOrFail('wiki'))['clashes'];

    expect($clashes[0]['suggestion'])->toBe(3309);
});

test('a port an add-on publishes clashes too', function () {
    app(Dockyard::class)->createAddon(AddonType::MySql, 'Main DB', ports: ['main' => 3306]);
    linkMysqlProject('shop');

    $clashes = app(Dockyard::class)->hostPorts(Project::findBySlugOrFail('shop'))['clashes'];

    expect(array_column($clashes[0]['others'], 'name'))->toBe(['main-db']);
});

test('moving the port rewrites it in the override and ends the clash', function () {
    linkMysqlProject('blog');
    $path = linkMysqlProject('shop');

    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, 3307);
    app(Dockyard::class)->start('shop');

    $hostPorts = app(Dockyard::class)->hostPorts(Project::findBySlugOrFail('shop'));

    expect(overridePorts('shop', 'db'))->toEqual(new TaggedValue('override', [['target' => 3306, 'published' => '3307']]))
        ->and(file_get_contents("{$path}/compose.yaml"))->toBe(mysqlCompose())
        ->and($hostPorts['clashes'])->toBe([])
        ->and($hostPorts['choices'])->toBe([['service' => 'db', 'port' => 3306, 'to' => 3307]]);
});

test('a port that is no longer published leaves the service without it', function () {
    linkMysqlProject('shop');

    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, null);
    app(Dockyard::class)->start('shop');

    expect(overridePorts('shop', 'db'))->toEqual(new TaggedValue('reset', []));
});

test('choosing the same port undoes the choice', function () {
    linkMysqlProject('shop');
    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, 3307);

    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, 3306);
    app(Dockyard::class)->start('shop');

    expect(app(Dockyard::class)->hostPorts(Project::findBySlugOrFail('shop'))['choices'])->toBe([])
        ->and(overridePorts('shop', 'db'))->toBeNull();
});

test('a port the service does not publish cannot be moved', function () {
    linkMysqlProject('shop');

    app(Dockyard::class)->choosePublishedPort('shop', 'db', 5432, 5433);
})->throws(DockyardException::class, '`db` does not publish the port 5432.');

test('a project does not start while a running one publishes the same port', function () {
    linkMysqlProject('blog');
    linkMysqlProject('shop');
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running'], 'blog' => ['db' => 'running']]);

    expect(fn () => app(Dockyard::class)->start('shop'))
        ->toThrow(DockyardException::class, 'blog (db), which is running, also publishes the port 3306 that `db` publishes.');

    $this->assertComposeDidntRun('shop', 'up');
});

test('a stopped project that publishes the same port does not keep another from starting', function () {
    linkMysqlProject('blog');
    linkMysqlProject('shop');
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running'], 'blog' => ['db' => 'exited']]);

    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
});

test('two projects with the same port start together once one is moved', function () {
    linkMysqlProject('blog');
    linkMysqlProject('shop');
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running'], 'blog' => ['db' => 'running']]);

    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, 3307);
    app(Dockyard::class)->start('shop');

    $this->assertComposeRan('shop', ['up', '-d', '--remove-orphans']);
});

test('a port inside a range cannot be moved', function (?int $to) {
    $path = $this->projectFolder('shop', ['compose.yaml' => "services:\n  web:\n    image: nginx\n    ports: [\"8000-8001:8000-8001\"]\n"]);
    app(Dockyard::class)->link($path, https: false);

    app(Dockyard::class)->choosePublishedPort('shop', 'web', 8000, $to);
})->with([9000, null])->throws(DockyardException::class, '`web` publishes the port 8000 inside a range, which Dockyard cannot move.');

test('a port of the router cannot be moved', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => "services:\n  web:\n    image: nginx\n    ports: [\"80:80\"]\n"]);
    app(Dockyard::class)->link($path, https: false);

    app(Dockyard::class)->choosePublishedPort('shop', 'web', 80, 8080);
})->throws(DockyardException::class, 'The router uses the port 80, so Dockyard already stops `web` from publishing it.');

test('a port cannot be moved onto a port of the router', function () {
    linkMysqlProject('shop');

    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, 443);
})->throws(DockyardException::class, 'The router uses the port 443. Choose another port.');

test('a port cannot be moved onto one the project already publishes', function (int $to) {
    $path = $this->projectFolder('shop', ['compose.yaml' => "services:\n  db:\n    image: mysql\n    ports: [\"3306:3306\"]\n  cache:\n    image: redis\n    ports: [\"6379:6379\", \"6390:6390\"]\n"]);
    app(Dockyard::class)->link($path, https: false);
    app(Dockyard::class)->choosePublishedPort('shop', 'cache', 6390, 6380);

    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, $to);
})->with([
    'as the compose file says' => 6379,
    'after the user moved it' => 6380,
])->throws(DockyardException::class, '`cache` already publishes the port');

test('a choice that Dockyard can no longer apply can still be undone', function (string $ports, int $port) {
    $path = $this->projectFolder('shop', ['compose.yaml' => "services:\n  web:\n    image: nginx\n    ports: [\"{$ports}\"]\n"]);
    app(Dockyard::class)->link($path, https: false);
    Project::findBySlugOrFail('shop')->services()->firstOrCreate(['name' => 'web'], ['source' => ServiceSource::Detected])->update(['published_ports' => [$port => 9000]]);

    app(Dockyard::class)->choosePublishedPort('shop', 'web', $port, $port);

    expect(app(Dockyard::class)->hostPorts(Project::findBySlugOrFail('shop'))['choices'])->toBe([]);
})->with([
    'a port the router now uses' => ['80:80', 80],
    'a port inside a range' => ['8000-8001:8000-8001', 8000],
]);

test('moving a port again replaces the choice instead of clashing with it', function () {
    linkMysqlProject('shop');
    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, 3307);

    app(Dockyard::class)->choosePublishedPort('shop', 'db', 3306, 3307);

    expect(app(Dockyard::class)->hostPorts(Project::findBySlugOrFail('shop'))['choices'])->toBe([['service' => 'db', 'port' => 3306, 'to' => 3307]]);
});

test('the proposed port never goes past the last port', function () {
    foreach (['blog', 'shop'] as $slug) {
        $compose = str_replace('3306:3306', '65534:3306', mysqlCompose());
        app(Dockyard::class)->link($this->projectFolder($slug, ['compose.yaml' => $compose]), https: false);
    }
    $this->host->shouldReceive('portInUse')->andReturnUsing(fn (int $port) => $port === 65535);

    $clashes = app(Dockyard::class)->hostPorts(Project::findBySlugOrFail('shop'))['clashes'];

    expect($clashes[0]['suggestion'])->toBe(65533);
});
