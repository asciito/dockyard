<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Projects\ProjectCompose;
use App\Dockyard\Support\ServiceSource;
use App\Models\Project;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

/*
 * With the docker CLI there, a project's compose files are read as Compose
 * resolves them (`docker compose config`), and the reading is kept until
 * the files or the folder's `.env` change. Without it, or when Compose
 * cannot read them, Dockyard reads the file on its own and says so.
 */

/** What `docker compose config` asks for. */
const CONFIG_COMMAND = "*'config' '--format' 'json'*";

/**
 * The model Compose resolves for the `shop` folder in $path: its web
 * service publishes the port its `.env` gives, mounts the folder in the
 * long syntax, and an `admin` service comes from an included file.
 *
 * @return array<string, mixed>
 */
function resolvedShopModel(string $path): array
{
    return [
        'name' => 'shop',
        'services' => [
            'web' => [
                'image' => 'nginx',
                'ports' => [['mode' => 'ingress', 'target' => 80, 'published' => '9090', 'protocol' => 'tcp']],
                'volumes' => [['type' => 'bind', 'source' => $path, 'target' => '/var/www/html', 'bind' => ['create_host_path' => true]]],
                'networks' => ['default' => null],
            ],
            'admin' => [
                'image' => 'adminer',
                'expose' => ['8080'],
                'labels' => ['dockyard.host' => 'admin'],
                'networks' => ['default' => null],
            ],
        ],
        'networks' => ['default' => ['name' => 'shop_default']],
    ];
}

/** The `shop` folder: its compose only says what the model does not. */
function shopFolder(): string
{
    return test()->projectFolder('shop', [
        'compose.yaml' => "include: [admin.yaml]\nservices:\n  web:\n    image: nginx\n    ports: ['\${WEB_PORT:-8080}:80']\n",
        'admin.yaml' => "services:\n  admin:\n    image: adminer\n",
        '.env' => "WEB_PORT=9090\n",
    ]);
}

function assertComposeConfigRan(int $times): void
{
    Process::assertRanTimes(fn (PendingProcess $process) => str_contains(implode(' ', (array) $process->command), 'config --format json'), $times);
}

test('a project is read as compose resolves it, with included files and variables', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode(resolvedShopModel($path)))]);

    $project = app(Dockyard::class)->link($path);
    $report = app(Dockyard::class)->inspect($project);

    expect($report->resolved)->toBeTrue()
        ->and($report->approximation)->toBeNull()
        ->and($report->serviceNames())->toBe(['web', 'admin'])
        ->and($report->services['web']['mappings'])->toBe([['published' => [9090], 'targets' => [80], 'host_ip' => null]])
        ->and($report->routes)->toBe(['admin' => ['service' => 'admin', 'port' => 8080]])
        ->and($report->bindMounts('web', $path)[0]->target)->toBe('/var/www/html');

    expect($project->services()->where('name', 'admin')->value('source'))->toBe(ServiceSource::Label);
    $this->assertComposeRan('shop', ['config', '--format', 'json'], ["{$path}/compose.yaml"], $path);
});

test('the reading is kept until the compose or its env file changes', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode(resolvedShopModel($path)))]);

    $project = app(Dockyard::class)->link($path);
    app(Dockyard::class)->inspect(Project::findBySlugOrFail('shop'));
    assertComposeConfigRan(1);

    file_put_contents("{$path}/.env", "WEB_PORT=9191\n");
    app(Dockyard::class)->inspect(Project::findBySlugOrFail('shop'));
    app(Dockyard::class)->inspect(Project::findBySlugOrFail('shop'));
    assertComposeConfigRan(2);
});

test('a project override written after linking is read with the compose files', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode(resolvedShopModel($path)))]);
    app(Dockyard::class)->link($path);

    file_put_contents("{$path}/compose.dockyard.yml", "services:\n  search:\n    image: getmeili/meilisearch\n");
    app(Dockyard::class)->inspect(Project::findBySlugOrFail('shop'));

    assertComposeConfigRan(2);
    $this->assertComposeRan('shop', ['config', '--format', 'json'], ["{$path}/compose.yaml", "{$path}/compose.dockyard.yml"], $path);
});

test('a sync asks compose again', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode(resolvedShopModel($path)))]);

    app(Dockyard::class)->link($path);
    app(Dockyard::class)->sync();

    assertComposeConfigRan(2);
});

test('when compose cannot read the files, they are read on their own and the reading says why', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result(errorOutput: 'required variable DB_PASSWORD is missing a value', exitCode: 1)]);

    app(Dockyard::class)->link($path);
    $report = app(Dockyard::class)->inspect(Project::findBySlugOrFail('shop'));

    expect($report->resolved)->toBeFalse()
        ->and($report->serviceNames())->toBe(['web'])
        ->and($report->services['web']['mappings'][0]['published'])->toBe([9090])
        ->and($report->approximation?->english())->toContain('may miss override files')
        ->and($report->approximation?->english())->toContain('required variable DB_PASSWORD is missing a value');

    // The failure is kept too: Compose is not asked again until the files change.
    assertComposeConfigRan(1);
});

test('without the docker cli the compose is read without asking compose', function () {
    $this->fakeDocker();

    $project = app(Dockyard::class)->link(shopFolder());
    $report = app(Dockyard::class)->inspect($project);

    expect($report->resolved)->toBeFalse()
        ->and($report->approximation)->toBeNull()
        ->and($project->fresh()->compose_model)->toBeNull();
    assertComposeConfigRan(0);
});

test('the kept reading leaves out what dockyard does not read, such as the environment', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $model = resolvedShopModel($path);
    $model['services']['web']['environment'] = ['DB_PASSWORD' => 'hunter2'];
    $model['services']['web']['build'] = ['context' => $path, 'args' => ['TOKEN' => 'hunter2']];
    $model['services']['web']['labels'] = ['dockyard.port' => '80', 'com.example.token' => 'hunter2'];
    $model['services']['web']['networks'] = ['default' => ['aliases' => ['hunter2'], 'ipv4_address' => '172.20.0.5']];
    $model['volumes'] = ['data' => ['name' => 'shop_data', 'driver_opts' => ['password' => 'hunter2']], 'shared' => ['external' => true]];
    $model['secrets'] = ['db' => ['environment' => 'hunter2']];
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode($model))]);

    app(Dockyard::class)->link($path);
    $fresh = app(ProjectCompose::class)->inspect(Project::findBySlugOrFail('shop'), fresh: true);
    $kept = app(ProjectCompose::class)->inspect(Project::findBySlugOrFail('shop'));

    expect(json_encode(Project::findBySlugOrFail('shop')->compose_model))->not->toContain('hunter2')
        ->and($kept->raw['volumes'] ?? null)->toBe(['data' => [], 'shared' => ['external' => true]])
        ->and($kept->raw['services']['web']['networks'] ?? null)->toBe(['default' => null])
        ->and($kept->services)->toBe($fresh->services)
        ->and($kept->routes)->toBe($fresh->routes)
        ->and($kept->networkKey)->toBe($fresh->networkKey)
        ->and($kept->bindMounts('web', $path))->toEqual($fresh->bindMounts('web', $path));
});

test('updating dockyard forgets the readings kept whole, environment included, and compose is asked again', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode(resolvedShopModel($path)))]);
    $project = app(Dockyard::class)->link($path);
    $whole = resolvedShopModel($path);
    $whole['services']['web']['environment'] = ['DB_PASSWORD' => 'hunter2'];
    $project->rememberComposeReading([...$project->fresh()->compose_model, 'model' => $whole]);

    (require base_path('database/migrations/dockyard/2026_12_11_000956_forget_stored_compose_models.php'))->up();

    expect($project->fresh()->compose_model)->toBeNull();

    app(ProjectCompose::class)->inspect($project->fresh());

    assertComposeConfigRan(2);
    expect(json_encode($project->fresh()->compose_model))->not->toContain('hunter2')
        ->and($project->fresh()->compose_model['model'] ?? null)->toBeArray();
});

test('starting a project asks compose again, since a changed included file keeps the fingerprint', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [CONFIG_COMMAND => Process::result((string) json_encode(resolvedShopModel($path)))]);

    app(Dockyard::class)->link($path, https: false);
    assertComposeConfigRan(1);

    file_put_contents("{$path}/admin.yaml", "services:\n  admin:\n    image: adminer\n    expose: ['9000']\n");
    app(Dockyard::class)->start('shop');

    assertComposeConfigRan(2);
});

test('a renamed project is read as the compose project it keeps running as', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode(resolvedShopModel($path)))]);
    app(Dockyard::class)->link($path);

    app(Dockyard::class)->rename('shop', 'Store');

    assertComposeConfigRan(2);
    $this->assertComposeDidntRun('store', 'config');
});

test('a folder linked under a slug another project runs as is read as the compose project it gets', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode(resolvedShopModel($path)))]);
    app(Dockyard::class)->link($path);
    app(Dockyard::class)->rename('shop', 'Store');
    $other = test()->projectFolder('other-shop', ['compose.yaml' => "services:\n  web:\n    image: nginx\n"]);

    $project = app(Dockyard::class)->link($other, 'Shop');

    expect($project->composeProjectName())->toBe('shop-1');
    $this->assertComposeRan('shop-1', ['config', '--format', 'json'], ["{$other}/compose.yaml"], $other);
});

test('the command of a service is kept only when it is one of the drafts\', and its user always', function () {
    installDockerCli($this->dockerBinary);
    $path = shopFolder();
    $model = resolvedShopModel($path);
    $model['services']['web'] += ['command' => ['sh', '-c', 'npm install && exec npm run dev'], 'user' => 'node', 'entrypoint' => ['/start.sh', '--token=hunter2']];
    $model['services']['admin'] += ['command' => ['adminer', '--password=hunter2'], 'entrypoint' => null];
    $this->fakeDocker(results: [CONFIG_COMMAND => Process::result((string) json_encode($model))]);

    app(Dockyard::class)->link($path);
    $kept = Project::findBySlugOrFail('shop')->compose_model['model']['services'];

    expect($kept['web'])->toMatchArray(['command' => ['sh', '-c', 'npm install && exec npm run dev'], 'user' => 'node', 'entrypoint' => true])
        ->and($kept['admin'])->not->toHaveKeys(['command', 'entrypoint'])
        ->and(json_encode($kept))->not->toContain('hunter2');
});
