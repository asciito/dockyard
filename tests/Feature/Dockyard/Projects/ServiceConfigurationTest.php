<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\ServiceChoice;
use App\Dockyard\Support\ServiceSource;
use App\Models\Project;
use Symfony\Component\Yaml\Yaml;

/*
 * What the user chooses for a service wins over the `dockyard.*` labels of
 * the compose file, and those over what Dockyard detects.
 * The choice lives in project_services; the compose file is never touched.
 */

beforeEach(function () {
    $this->fakeDocker();
});

/**
 * An app with an admin panel and a Vite server the labels route at
 * vite.<slug>.localhost, and a database.
 */
function panelCompose(): string
{
    return <<<'YAML'
services:
  app:
    image: php
    expose: ["8080"]
  panel:
    image: adminer
    expose: ["9000"]
  vite:
    image: node
    ports: ["5173:5173"]
    labels:
      dockyard.host: vite
      dockyard.vite: "true"
  db:
    image: mysql
YAML;
}

/**
 * The project's services, as Dockyard routes them.
 *
 * @return array<string, array{host: ?string, port: ?int, vite: bool, source: ServiceSource, web: bool}>
 */
function routedServices(string $slug = 'shop'): array
{
    $dockyard = app(Dockyard::class);
    $rows = [];

    foreach ($dockyard->services(Project::findBySlugOrFail($slug)) as $row) {
        $rows[$row['name']] = ['host' => $row['host'], 'port' => $row['port'], 'vite' => $row['is_vite'], 'source' => $row['source'], 'web' => $row['is_web']];
    }

    return $rows;
}

function dockyardOverride(string $slug = 'shop'): array
{
    return Yaml::parse((string) file_get_contents(app(Paths::class)->override($slug)), Yaml::PARSE_CUSTOM_TAGS);
}

test('a second web service gets a subdomain without touching the compose file', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => panelCompose()]);
    app(Dockyard::class)->link($path, https: false);

    app(Dockyard::class)->configureService('shop', 'panel', new ServiceChoice(web: false, host: 'Admin', port: null, vite: false));

    expect(file_get_contents("{$path}/compose.yaml"))->toBe(panelCompose())
        ->and(routedServices()['panel'])->toBe(['host' => 'admin', 'port' => 9000, 'vite' => false, 'source' => ServiceSource::User, 'web' => false])
        ->and(dockyardOverride()['services']['panel']['networks']['dockyard']['aliases'])->toBe(['shop-admin'])
        ->and(app(Dockyard::class)->siteConfig(app(Dockyard::class)->projectOrFail('shop')))->toContain('admin.shop.localhost')->toContain('shop-admin:9000');
});

test('the choice of the user wins over the labels, and the labels over the detection', function () {
    app(Dockyard::class)->link($this->projectFolder('shop', ['compose.yaml' => panelCompose()]), https: false);

    expect(routedServices()['vite']['source'])->toBe(ServiceSource::Label)
        ->and(routedServices()['db']['source'])->toBe(ServiceSource::Detected);

    app(Dockyard::class)->configureService('shop', 'vite', new ServiceChoice(web: false, host: null, port: 5173, vite: false));
    app(Dockyard::class)->sync();

    expect(routedServices()['vite'])->toBe(['host' => null, 'port' => 5173, 'vite' => false, 'source' => ServiceSource::User, 'web' => false])
        ->and(dockyardOverride()['services'])->not->toHaveKey('vite');
});

test('choosing another web service points the domain at it', function () {
    app(Dockyard::class)->link($this->projectFolder('shop', ['compose.yaml' => panelCompose()]), https: false);

    app(Dockyard::class)->configureService('shop', 'panel', new ServiceChoice(web: true, host: 'ignored', port: null, vite: false));

    $project = Project::findBySlugOrFail('shop');
    expect($project->webService->name)->toBe('panel')
        ->and($project->webService->port)->toBe(9000)
        ->and($project->webService->source)->toBe(ServiceSource::User)
        ->and(routedServices()['panel']['host'])->toBeNull()
        ->and(dockyardOverride()['services']['panel']['networks']['dockyard']['aliases'])->toBe(['shop']);
});

test('a choice is refused before anything is saved', function (ServiceChoice $choice, string $service, string $message) {
    app(Dockyard::class)->link($this->projectFolder('shop', ['compose.yaml' => panelCompose()]), https: false);

    expect(fn () => app(Dockyard::class)->assertCanConfigureService('shop', $service, $choice))->toThrow(DockyardException::class, $message);
    expect(routedServices()['panel']['source'])->toBe(ServiceSource::Detected);
})->with([
    'a host that is not a dns label' => [new ServiceChoice(false, 'my.panel', null, false), 'panel', 'single DNS label'],
    'a host another service uses' => [new ServiceChoice(false, 'vite', null, false), 'panel', '`vite` already uses the subdomain vite.'],
    'a port out of range' => [new ServiceChoice(false, null, 70000, false), 'panel', 'between 1 and 65535'],
    'a service the compose file does not have' => [new ServiceChoice(false, 'x', null, false), 'nope', 'no service named [nope]'],
]);

test('a choice is refused when the network alias it gives the service is already on the shared network', function (string $taker, ServiceChoice $choice, string $message) {
    app(Dockyard::class)->link($this->projectFolder('shop', ['compose.yaml' => panelCompose()]), https: false);

    if ($taker === 'an add-on') {
        app(Dockyard::class)->createAddon(AddonType::Postgres, 'shop-admin');
    } else {
        $this->linked($taker, panelCompose());
    }

    expect(fn () => app(Dockyard::class)->assertCanConfigureService('shop', 'panel', $choice))->toThrow(DockyardException::class, $message);
    expect(routedServices()['panel']['source'])->toBe(ServiceSource::Detected);
})->with([
    'another project' => ['shop-admin', new ServiceChoice(false, 'admin', null, false), '`panel` would join the shared network as [shop-admin], which the project [shop-admin] already uses.'],
    'a service of another project' => ['shop-a', new ServiceChoice(false, 'a-vite', null, false), '`panel` would join the shared network as [shop-a-vite], which the project [shop-a] already uses.'],
    'an add-on' => ['an add-on', new ServiceChoice(false, 'admin', null, false), '`panel` would join the shared network as [shop-admin], which an add-on already uses.'],
    'a vite server' => ['shop-panel', new ServiceChoice(false, null, null, true), '`panel` would join the shared network as [shop-panel], which the project [shop-panel] already uses.'],
]);

test('a service the user configured that leaves the compose file is kept with a warning', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => panelCompose()]);
    app(Dockyard::class)->link($path, https: false);
    app(Dockyard::class)->configureService('shop', 'panel', new ServiceChoice(false, 'admin', null, false));

    file_put_contents("{$path}/compose.yaml", str_replace("  panel:\n    image: adminer\n    expose: [\"9000\"]\n", '', panelCompose()));
    app(Dockyard::class)->sync();

    $report = app(Dockyard::class)->inspect(Project::findBySlugOrFail('shop'));
    $panel = collect(app(Dockyard::class)->services(Project::findBySlugOrFail('shop')))->firstWhere('name', 'panel');

    expect($panel['in_compose'])->toBeFalse()
        ->and($panel['host'])->toBe('admin')
        ->and($report->routes)->not->toHaveKey('admin')
        ->and(array_map(fn ($warning) => $warning->english(), $report->warnings))
        ->toContain('You configured `panel`, but the compose file no longer has it. Its settings are kept in case it comes back.');
});

test('resetting a service lets the compose file decide again', function () {
    app(Dockyard::class)->link($this->projectFolder('shop', ['compose.yaml' => panelCompose()]), https: false);
    app(Dockyard::class)->configureService('shop', 'vite', new ServiceChoice(false, 'assets', null, false));

    app(Dockyard::class)->resetService('shop', 'vite');

    expect(routedServices()['vite'])->toBe(['host' => 'vite', 'port' => 5173, 'vite' => true, 'source' => ServiceSource::Label, 'web' => false]);
});

test('resetting the web service the user chose gives the domain back to the one of the compose file', function () {
    app(Dockyard::class)->link($this->projectFolder('shop', ['compose.yaml' => panelCompose()]), https: false);
    app(Dockyard::class)->configureService('shop', 'panel', new ServiceChoice(true, null, null, false));

    app(Dockyard::class)->resetService('shop', 'panel');

    $web = Project::findBySlugOrFail('shop')->webService;
    expect($web->name)->toBe('app')
        ->and($web->source)->toBe(ServiceSource::Detected)
        ->and(routedServices()['panel']['source'])->toBe(ServiceSource::Detected);
});

test('resetting the web service keeps it when the compose file cannot be read', function (?string $compose) {
    $path = $this->projectFolder('shop', ['compose.yaml' => panelCompose()]);
    app(Dockyard::class)->link($path, https: false);
    app(Dockyard::class)->configureService('shop', 'panel', new ServiceChoice(true, null, null, false));

    $compose === null ? unlink("{$path}/compose.yaml") : file_put_contents("{$path}/compose.yaml", $compose);
    $project = app(Dockyard::class)->resetService('shop', 'panel');

    expect($project->webService?->name)->toBe('panel')
        ->and(Project::findBySlugOrFail('shop')->webService?->name)->toBe('panel')
        ->and(Project::findBySlugOrFail('shop')->webService?->source)->toBe(ServiceSource::User);
})->with([
    'missing' => [null],
    'without services' => ["services: {}\n"],
    'not valid with services' => ["services:\n  panel:\n    image: adminer\n    labels:\n      dockyard.port: abc\n"],
]);
