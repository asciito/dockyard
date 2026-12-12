<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Support\ServiceSource;
use App\Models\Project;
use App\Models\ProjectService;

/*
 * Each service of a project's compose file gets a row in project_services
 * when the project is registered and on every sync, with the settings its
 * `dockyard.*` labels give or Dockyard detects.
 */

beforeEach(function () {
    $this->fakeDocker();
});

/**
 * The routable compose plus a `vite` service that its labels route at
 * vite.<slug>.localhost on 5173.
 */
function composeWithVite(): string
{
    $vite = <<<'YAML'
  vite:
    image: node
    labels:
      dockyard.host: vite
      dockyard.port: "5173"
      dockyard.vite: "true"

YAML;

    return str_replace("  db:\n", $vite.'  db:'."\n", test()->routableCompose());
}

/**
 * @return array<string, array{is_web: bool, host: ?string, port: ?int, is_vite: bool, source: ServiceSource}>
 */
function savedServices(string $slug): array
{
    return Project::findBySlugOrFail($slug)->services()->orderBy('name')->get()
        ->mapWithKeys(fn (ProjectService $service) => [$service->name => [
            'is_web' => $service->is_web,
            'host' => $service->host,
            'port' => $service->port,
            'is_vite' => $service->is_vite,
            'source' => $service->source,
        ]])
        ->all();
}

test('registering a project saves every service of its compose with where its settings come from', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => composeWithVite()]);

    app(Dockyard::class)->link($path);

    expect(savedServices('shop'))->toBe([
        'db' => ['is_web' => false, 'host' => null, 'port' => null, 'is_vite' => false, 'source' => ServiceSource::Detected],
        'vite' => ['is_web' => false, 'host' => 'vite', 'port' => 5173, 'is_vite' => true, 'source' => ServiceSource::Label],
        'web' => ['is_web' => true, 'host' => null, 'port' => 80, 'is_vite' => false, 'source' => ServiceSource::Detected],
    ]);
});

test('a sync saves the services added to the compose and forgets the ones removed', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);
    app(Dockyard::class)->link($path);
    file_put_contents("{$path}/compose.yaml", str_replace("  db:\n    image: postgres\n", "  cache:\n    image: redis\n    expose: [\"6379\"]\n", $this->routableCompose()));

    app(Dockyard::class)->sync();

    expect(savedServices('shop'))->toBe([
        'cache' => ['is_web' => false, 'host' => null, 'port' => 6379, 'is_vite' => false, 'source' => ServiceSource::Detected],
        'web' => ['is_web' => true, 'host' => null, 'port' => 80, 'is_vite' => false, 'source' => ServiceSource::Detected],
    ]);
});

test('a sync keeps what the user chose for a service, even when the compose no longer has it', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);
    $project = app(Dockyard::class)->link($path);
    $project->services()->where('name', 'db')->update(['port' => 5432, 'source' => ServiceSource::User]);
    ProjectService::factory()->fromUser()->for($project)->create(['name' => 'admin', 'port' => 8080]);

    app(Dockyard::class)->sync();

    expect(savedServices('shop'))->toMatchArray([
        'admin' => ['is_web' => false, 'host' => null, 'port' => 8080, 'is_vite' => false, 'source' => ServiceSource::User],
        'db' => ['is_web' => false, 'host' => null, 'port' => 5432, 'is_vite' => false, 'source' => ServiceSource::User],
    ]);
});

test('a sync leaves the services as they were when the compose cannot be read', function (string $compose) {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);
    app(Dockyard::class)->link($path);
    $before = savedServices('shop');

    $compose === '' ? unlink("{$path}/compose.yaml") : file_put_contents("{$path}/compose.yaml", $compose);
    app(Dockyard::class)->sync();

    expect(savedServices('shop'))->toBe($before);
})->with([
    'removed' => '',
    'not valid' => "services: [\n",
]);

test('reading the same compose again writes nothing to the database', function () {
    $this->travelTo('2026-12-05 10:00:00');
    $path = $this->projectFolder('shop', ['compose.yaml' => composeWithVite()]);
    app(Dockyard::class)->link($path);
    $this->travel(1)->hour();

    app(Dockyard::class)->sync();

    $updated = ProjectService::query()->pluck('updated_at')->map->toDateTimeString()->unique()->all();
    expect($updated)->toBe(['2026-12-05 10:00:00']);
});
