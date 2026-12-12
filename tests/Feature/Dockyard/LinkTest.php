<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\InvalidComposeException;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\ServiceSource;
use App\Dockyard\Support\Warnings;
use App\Models\Project;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->fakeDocker();
});

test('link registers a project with a slug from folder name', function () {
    $path = $this->projectFolder('My Shop_App', ['docker-compose.yml' => $this->routableCompose(alias: 'my-shop-app'), 'composer.json' => '{"require":{"laravel/framework":"^12"}}']);

    $project = app(Dockyard::class)->link($path);

    expect($project->slug)->toBe('my-shop-app');
    expect($project->name)->toBe('My Shop_App');
    expect($project->webService->name)->toBe('web');
    expect($project->webService->port)->toBe(80);
    expect($project->https)->toBeTrue();
    expect(app(Dockyard::class)->project('my-shop-app')?->path)->toBe($path);
});

test('link refuses a folder with a name that dockyard uses itself', function (string $folder) {
    $path = $this->projectFolder($folder, ['compose.yaml' => $this->routableCompose()]);

    expect(fn () => app(Dockyard::class)->link($path))
        ->toThrow(DockyardException::class, 'is reserved by Dockyard. Register the folder under another name with --name');

    expect(app(Dockyard::class)->projects())->toBeEmpty();
    expect(app(Dockyard::class)->link($path, name: 'yard')->slug)->toBe('yard');
})->with(['the router' => 'dockyard', 'an add-on' => 'dockyard-addon-db']);

test('link writes a plain http site while the project has no certificate', function () {
    $this->linked('shop');

    $site = file_get_contents(app(Paths::class)->site('shop'));

    expect($site)->toContain('http://shop.localhost');
    expect($site)->toContain('reverse_proxy shop:80');
    expect($site)->not->toContain('tls ');
});

test('https site is written once certificate exists', function () {
    $paths = app(Paths::class);
    $paths->ensure();
    file_put_contents($paths->certificate('blog'), 'cert');
    file_put_contents($paths->certificateKey('blog'), 'key');

    $this->linked('blog');

    $site = file_get_contents($paths->site('blog'));
    expect($site)->toContain('redir https://{host}{uri} permanent');
    expect($site)->toContain('https://blog.localhost, https://*.blog.localhost');
    expect($site)->toContain('tls /certs/blog.pem /certs/blog-key.pem');
});

test('relinking same folder overwrites and keeps custom settings', function () {
    $path = $this->projectFolder('api', ['compose.yaml' => $this->routableCompose('web', 8000)]);
    $dockyard = app(Dockyard::class);
    $dockyard->link($path, https: false);
    $dockyard->update('api', ['upstream_port' => 9000]);

    $project = $dockyard->link($path);

    expect($project->webService->port)->toBe(9000);
    expect($project->webService->source)->toBe(ServiceSource::User);
    expect($project->https)->toBeFalse();
    expect($dockyard->projects())->toHaveCount(1);
});

test('link records who chose the web service', function (string $compose, ?string $service, ServiceSource $source) {
    $path = $this->projectFolder('shop', ['compose.yaml' => $compose]);

    $project = app(Dockyard::class)->link($path, upstreamService: $service);

    expect($project->fresh()->webService->source)->toBe($source);
})->with([
    'dockyard, from the compose' => ["services:\n  web:\n    image: nginx\n    expose: ['80']\n", null, ServiceSource::Detected],
    'the labels of the compose' => ["services:\n  web:\n    image: nginx\n    labels:\n      dockyard.port: '8080'\n", null, ServiceSource::Label],
    'the user, with --service' => ["services:\n  web:\n    image: nginx\n    expose: ['80']\n", 'web', ServiceSource::User],
]);

test('saving the settings without changing the web service leaves it to the compose', function () {
    $this->linked('shop');

    $project = app(Dockyard::class)->update('shop', ['name' => 'Tienda', 'upstream_service' => 'web', 'upstream_port' => 80]);

    expect($project->name)->toBe('Tienda');
    expect($project->fresh()->webService->source)->toBe(ServiceSource::Detected);
});

test('link explains a name that another process registers at the same moment', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose(alias: 'shop')]);
    // The other process saves "shop" after link() checked that it was free.
    Project::creating(fn () => Project::withoutEvents(fn () => Project::factory()->create(['slug' => 'shop'])));

    expect(fn () => app(Dockyard::class)->link($path))
        ->toThrow(DockyardException::class, 'Another Dockyard process registered [shop]');

    expect(app(Paths::class)->site('shop'))->not->toBeFile();
});

test('relinking a folder keeps its slug and the name the user gave it', function () {
    $path = $this->linked('api')->path;
    $dockyard = app(Dockyard::class);
    $dockyard->update('api', ['name' => 'Backend API']);

    $project = $dockyard->link($path);

    expect([$project->slug, $project->name])->toBe(['api', 'Backend API']);
    expect($dockyard->projects()->keys()->all())->toBe(['api']);
});

test('relinking a folder accepts a new name that keeps its slug', function () {
    $path = $this->linked('api')->path;

    $project = app(Dockyard::class)->link($path, name: 'API');

    expect([$project->slug, $project->name])->toBe(['api', 'API']);
});

test('link refuses a name that would change the slug of a registered folder', function () {
    $path = $this->linked('api')->path;

    expect(fn () => app(Dockyard::class)->link($path, name: 'backend'))
        ->toThrow(DockyardException::class, 'already registered as [api]. Use `dockyard rename`');
    expect(fn () => app(Dockyard::class)->assertCanLink($path, 'backend'))
        ->toThrow(DockyardException::class, 'already registered as [api]');

    expect(app(Dockyard::class)->projects()->keys()->all())->toBe(['api']);
});

test('link rejects a name already used by another folder', function () {
    $dockyard = app(Dockyard::class);
    $first = $this->projectFolder('one/app', ['compose.yaml' => $this->routableCompose()]);
    $second = $this->projectFolder('two/app', ['compose.yaml' => $this->routableCompose()]);
    $dockyard->link($first);

    expect(fn () => $dockyard->link($second))->toThrow(DockyardException::class, 'already used by '.$first.'. Register this folder under another name with --name');

    expect($dockyard->project('app')->path)->toBe($first);
});

test('a name that a service of another project takes on the shared network is refused', function (string $label) {
    $dockyard = app(Dockyard::class);
    $dockyard->link($this->projectFolder('shop', ['compose.yaml' => <<<YAML
services:
  web:
    image: nginx
    expose: ["80"]
  api:
    image: node
    expose: ["3000"]
    labels:
      {$label}
YAML]));
    $dockyard->link($this->projectFolder('blog', ['compose.yaml' => $this->routableCompose()]));

    expect(fn () => $dockyard->link($this->projectFolder('shop-api', ['compose.yaml' => $this->routableCompose()])))
        ->toThrow(DockyardException::class, 'The name [shop-api] is the network alias of a service of the project [shop].')
        ->and(fn () => $dockyard->rename('blog', 'Shop API'))
        ->toThrow(DockyardException::class, 'The name [shop-api] is the network alias of a service of the project [shop].');

    expect($dockyard->project('shop-api'))->toBeNull();
})->with(['a subdomain' => 'dockyard.host: api', 'a vite server' => 'dockyard.vite: "true"']);

test('a project is refused when the alias its compose labels give a service is already on the shared network', function (string $taker, string $message) {
    $dockyard = app(Dockyard::class);

    if ($taker === 'an add-on') {
        $dockyard->createAddon(AddonType::Postgres, 'shop-api');
    } else {
        $dockyard->link($this->projectFolder('shop-api', ['compose.yaml' => $this->routableCompose()]));
    }

    expect(fn () => $dockyard->link($this->projectFolder('shop', ['compose.yaml' => <<<'YAML'
services:
  web:
    image: nginx
    expose: ["80"]
  api:
    image: node
    expose: ["3000"]
    labels:
      dockyard.host: api
YAML])))->toThrow(DockyardException::class, $message);

    expect($dockyard->project('shop'))->toBeNull();
})->with([
    'another project' => ['a project', '`api` would join the shared network as [shop-api], which the project [shop-api] already uses.'],
    'an add-on' => ['an add-on', '`api` would join the shared network as [shop-api], which an add-on already uses.'],
]);

test('a rename is refused when the aliases of the project services under the new name are already on the shared network', function (string $taker, string $message) {
    $dockyard = app(Dockyard::class);
    $dockyard->link($this->projectFolder('shop', ['compose.yaml' => <<<'YAML'
services:
  web:
    image: nginx
    expose: ["80"]
  api:
    image: node
    expose: ["3000"]
    labels:
      dockyard.host: api
YAML]));

    if ($taker === 'an add-on') {
        $dockyard->createAddon(AddonType::Postgres, 'blog-api');
    } else {
        $dockyard->link($this->projectFolder('blog-api', ['compose.yaml' => $this->routableCompose()]));
    }

    expect(fn () => $dockyard->rename('shop', 'Blog'))->toThrow(DockyardException::class, $message);

    expect($dockyard->project('shop'))->not->toBeNull()
        ->and($dockyard->project('blog'))->toBeNull();
})->with([
    'another project' => ['a project', '`api` would join the shared network as [blog-api], which the project [blog-api] already uses.'],
    'an add-on' => ['an add-on', '`api` would join the shared network as [blog-api], which an add-on already uses.'],
]);

test('link with force takes over a name used by another folder', function () {
    $dockyard = app(Dockyard::class);
    $dockyard->link($this->projectFolder('one/app', ['compose.yaml' => $this->routableCompose()]));
    $second = $this->projectFolder('two/app', ['compose.yaml' => $this->routableCompose()]);

    $project = $dockyard->link($second, force: true);

    expect($project->path)->toBe($second);
});

test('link with force stops the project it replaces', function () {
    $this->fakeDocker(['app' => ['web' => 'running']]);
    $dockyard = app(Dockyard::class);
    $dockyard->link($this->projectFolder('one/app', ['compose.yaml' => $this->routableCompose()]));

    $dockyard->link($this->projectFolder('two/app', ['compose.yaml' => $this->routableCompose()]), force: true);

    $this->assertComposeRan('app', ['down', '--remove-orphans', '--timeout', '5'], files: []);
});

test('link with force removes the volumes and image of a generated project it replaces', function () {
    $this->fakeDocker();
    $dockyard = app(Dockyard::class);
    $first = $this->projectFolder('one/docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    $dockyard->link($first, compose: $dockyard->draftCompose($first, 'docs'), https: false);

    $dockyard->link($this->projectFolder('two/docs', ['compose.yaml' => $this->routableCompose(alias: 'docs')]), force: true);

    $this->assertComposeRan('docs', ['down', '--remove-orphans', '--timeout', '5', '--volumes', '--rmi', 'local'], files: []);
});

test('link with force keeps the volumes of the project it replaces when it cannot be saved', function () {
    $this->fakeDocker();
    $dockyard = app(Dockyard::class);
    $first = $this->projectFolder('one/docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    $dockyard->link($first, compose: $dockyard->draftCompose($first, 'docs'), https: false);
    // The other process saves "docs" after link() took the old one down.
    Project::creating(fn () => Project::withoutEvents(fn () => Project::factory()->create(['slug' => 'docs'])));

    expect(fn () => $dockyard->link($this->projectFolder('two/docs', ['compose.yaml' => $this->routableCompose(alias: 'docs')]), force: true))
        ->toThrow(DockyardException::class, 'Another Dockyard process registered [docs]');

    expect(Project::findBySlug('docs')->path)->toBe($first);
    $this->assertComposeRan('docs', ['down', '--remove-orphans', '--timeout', '5'], files: []);
    Process::assertDidntRun(fn (PendingProcess $process) => in_array('--volumes', (array) $process->command, true));
});

test('link with force warns when the volumes of the project it replaces cannot be removed', function () {
    $this->fakeDocker(results: ["*'--volumes'*" => Process::result(errorOutput: 'volume in use', exitCode: 1)]);
    $dockyard = app(Dockyard::class);
    $first = $this->projectFolder('one/docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    $dockyard->link($first, compose: $dockyard->draftCompose($first, 'docs'), https: false);
    $second = $this->projectFolder('two/docs', ['compose.yaml' => $this->routableCompose(alias: 'docs')]);

    $project = $dockyard->link($second, force: true);

    expect($project->path)->toBe($second);
    expect(implode("\n", inEnglish(app(Warnings::class)->pull())))->toContain('The volumes and images of docs could not be removed.');
});

test('link with force inherits nothing from the project it replaces', function () {
    $dockyard = app(Dockyard::class);
    $paths = app(Paths::class);
    $compose = "services:\n  web:\n    image: nginx\n  admin:\n    image: nginx\n";
    $first = $dockyard->link($this->projectFolder('one/app', ['compose.yaml' => $compose]), https: false);
    $dockyard->update('app', ['upstream_service' => 'admin', 'upstream_port' => 8080]);
    file_put_contents($dockyard->editableOverride('app'), "services:\n  web:\n    environment:\n      A: '1'\n");
    $this->travel(1)->day();

    $project = $dockyard->link($this->projectFolder('two/app', ['compose.yaml' => $compose]), force: true);

    expect($project->id)->not->toBe($first->id);
    expect($project->created_at->isToday())->toBeTrue();
    expect($project->https)->toBeTrue();
    expect([$project->webService->name, $project->webService->port])->toBe(['web', 80]);
    expect($paths->customOverride('app'))->not->toBeFile();
});

test('link with force does not take the generated compose of the project it replaces', function () {
    $dockyard = app(Dockyard::class);
    $first = $this->projectFolder('one/docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']);
    $dockyard->link($first, compose: $dockyard->draftCompose($first, 'docs'), https: false);

    expect(fn () => $dockyard->link($this->projectFolder('two/docs', ['package.json' => '{"devDependencies":{"vite":"^6"}}']), force: true))
        ->toThrow(InvalidComposeException::class);

    expect(Project::findBySlug('docs')->path)->toBe($first);
});

test('link and update keep line breaks and backslashes out of the name', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose(alias: 'shop')]);
    $dockyard = app(Dockyard::class);

    expect($dockyard->link($path, name: "Shop\nimport x\\")->name)->toBe('Shop import x');
    expect($dockyard->update('shop-import-x', ['name' => "Tienda\r\n\\"])->name)->toBe('Tienda');
});

test('update keeps the name when the new one has nothing left', function () {
    $this->linked('shop');

    expect(app(Dockyard::class)->update('shop', ['name' => "\n\\ "])->name)->toBe('shop');
});

test('link refuses a port outside 1 to 65535', function (int $port) {
    $path = $this->projectFolder('shop', ['compose.yaml' => $this->routableCompose()]);

    expect(fn () => app(Dockyard::class)->link($path, upstreamPort: $port))
        ->toThrow(DockyardException::class, 'The port must be between 1 and 65535.');

    expect(app(Dockyard::class)->projects())->toBeEmpty();
})->with(['zero' => 0, 'too high' => 99999]);

test('a compose without the shared network is linked through the override', function () {
    $compose = "services:\n  app:\n    image: php\n    ports: ['8080:80']\n";
    $path = $this->projectFolder('legacy', ['docker-compose.yml' => $compose]);
    $paths = app(Paths::class);

    $project = app(Dockyard::class)->link($path, https: false);

    expect($project->webService->name)->toBe('app');
    expect($project->webService->port)->toBe(80);
    expect(file_get_contents($path.'/docker-compose.yml'))->toBe($compose);
    expect(file_get_contents($paths->site('legacy')))->toContain('reverse_proxy legacy:80');
    expect(file_get_contents($paths->override('legacy')))->toContain('- legacy');
});

test('laravel projects mount the shell profile in the services that mount the project', function () {
    $paths = app(Paths::class);

    $this->linked('shop', compose: $this->mountedCompose(), files: ['artisan' => '']);

    $services = Yaml::parseFile($paths->override('shop'))['services'];
    expect($services['web']['volumes'])->toBe([$paths->shellProfile().':/etc/profile.d/dockyard.sh:ro']);
    expect($services)->not->toHaveKey('db');
    expect(file_get_contents($paths->shellProfile()))->toContain('artisan() {');
});

test('projects without an artisan file get no shell profile', function () {
    $this->linked('blog', compose: $this->mountedCompose());

    expect(Yaml::parseFile(app(Paths::class)->override('blog'))['services']['web'])->not->toHaveKey('volumes');
});

test('link refuses a web service with network_mode', function () {
    $path = $this->projectFolder('shop', ['compose.yaml' => "services:\n  vpn:\n    image: wireguard\n  web:\n    image: nginx\n    network_mode: 'service:vpn'\n"]);

    expect(fn () => app(Dockyard::class)->link($path, upstreamService: 'web'))
        ->toThrow(DockyardException::class, '`web` uses `network_mode: service:vpn`');
});
