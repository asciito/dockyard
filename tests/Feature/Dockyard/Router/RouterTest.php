<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']]);
});

test('reload reloads caddy in place while the local ca is unchanged', function () {
    $router = app(Router::class);

    $router->reload();
    $router->reload();

    Process::assertRanTimes(fn (PendingProcess $p) => $p->command === [$this->dockerBinary, 'exec', 'dockyard-caddy', 'caddy', 'reload', '--config', '/etc/caddy/Caddyfile', '--adapter', 'caddyfile', '--force'], 2);
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('restart', (array) $p->command, true));
});

test('reload restarts caddy when the local ca changes', function () {
    $router = app(Router::class);
    $paths = app(Paths::class);
    $router->reload();
    $this->installCa();

    $router->reload();

    Process::assertRan(fn (PendingProcess $p) => $p->command === [$this->dockerBinary, 'restart', 'dockyard-caddy']);
});

test('the router publishes its ports only on this computer by default', function () {
    app(Router::class)->writeFiles();

    $compose = Yaml::parseFile(app(Paths::class)->routerCompose());

    expect($compose['services']['caddy']['ports'])->toBe(['127.0.0.1:80:80', '[::1]:80:80', '127.0.0.1:443:443', '[::1]:443:443']);
});

test('the router publishes its ports on every interface when exposed to the network', function () {
    $dockyard = app(Dockyard::class);
    $dockyard->updateSettings(['expose_to_network' => true, 'http_port' => 8080]);

    app(Router::class)->writeFiles();

    $compose = Yaml::parseFile(app(Paths::class)->routerCompose());
    expect($compose['services']['caddy']['ports'])->toBe(['8080:80', '443:443']);
});

test('the router and its helper containers run pinned images', function () {
    $images = config('dockyard.images');
    $paths = app(Paths::class);

    app(Router::class)->writeFiles();

    expect($images)->each->toMatch('/:v?\d+\.\d+\.\d+(-[a-z]+)?$/');
    expect(Yaml::parseFile($paths->routerCompose())['services']['caddy']['image'])->toBe($images['caddy']);
    expect(file_get_contents($paths->snapshotDockerfile()))->toStartWith("FROM {$images['node']}\n");
    expect(Yaml::parseFile($paths->routerCompose())['services'])->toHaveKeys(['caddy', 'snapshot'])->not->toHaveKey('certs');
    expect($paths->router().'/certs.Dockerfile')->not->toBeFile();
});

test('caddy configurations are validated with the pinned caddy image', function () {
    app(Router::class)->validate();

    Process::assertRan(fn (PendingProcess $p) => in_array(config('dockyard.images.caddy'), (array) $p->command, true)
        && in_array('validate', (array) $p->command, true));
});

test('the snapshot container installs playwright from its lockfile', function () {
    $paths = app(Paths::class);

    app(Router::class)->writeFiles();

    expect(file_get_contents($paths->snapshotDockerfile()))
        ->toContain("COPY --chmod=0644 snapshot/package.json snapshot/package-lock.json ./\nRUN npm ci --ignore-scripts --no-audit --no-fund")
        ->toContain('RUN node node_modules/playwright-core/cli.js install --with-deps --only-shell')
        ->not->toContain('npm install');
    expect($paths->routerSnapshot('package.json'))->toBeFile();
    $lock = json_decode(file_get_contents($paths->routerSnapshot('package-lock.json')), true);
    $playwright = $lock['packages']['node_modules/playwright-core'];
    expect($playwright['integrity'])->toStartWith('sha512-');
});

test('the router compose file is replaced while the caddyfile is rewritten in place', function () {
    $router = app(Router::class);
    $paths = app(Paths::class);
    $router->writeFiles();
    $compose = fileinode($paths->routerCompose());
    $caddyfile = fileinode($paths->caddyfile());

    // Caddy mounts the Caddyfile on its own: a new file would never reach the container.
    app(Dockyard::class)->updateSettings(['http_port' => 8080]);
    $this->installCa();
    $router->writeFiles();

    clearstatcache();
    expect(fileinode($paths->routerCompose()))->not->toBe($compose)
        ->and(fileinode($paths->caddyfile()))->toBe($caddyfile);
});

test('the snapshot image is built only when it is missing or was built from other files', function (?string $inspected, bool $built) {
    $router = app(Router::class);
    $router->writeFiles();
    $inputs = Yaml::parseFile(app(Paths::class)->routerCompose())['services']['snapshot']['build']['labels']['dev.dockyard.inputs'];
    $inspect = $inspected === null ? Process::result(exitCode: 1) : Process::result(str_replace('{inputs}', $inputs, $inspected)."\n");
    $this->fakeDocker(results: ["*'image' 'inspect'*" => $inspect]);

    $router->snapshots([['slug' => 'shop', 'url' => 'http://shop.localhost', 'forwards' => []]]);

    $ranBuild = fn (PendingProcess $p) => str_ends_with(implode(' ', (array) $p->command), '--profile tools build snapshot');
    // The image it replaces has no name left: only Dockyard's label says whose it is.
    $removedOld = fn (PendingProcess $p) => array_slice((array) $p->command, 1) === ['image', 'prune', '--force', '--filter', 'label=dev.dockyard.inputs'];
    $built ? Process::assertRan($ranBuild) : Process::assertDidntRun($ranBuild);
    $built ? Process::assertRan($removedOld) : Process::assertDidntRun($removedOld);
})->with([
    'built from the same files' => ['{inputs}', false],
    'built from other files' => ['another-hash', true],
    'built before the label existed' => ['<no value>', true],
    'missing' => [null, true],
]);

test('a failed build leaves the image it was to replace, and one that cannot be removed does not stop the captures', function (string $failing, bool $captures) {
    $this->fakeDocker(results: [
        "*'image' 'inspect'*" => Process::result('another-hash'),
        $failing => Process::result(errorOutput: 'no space left on device', exitCode: 1),
        "*'run' '--rm' '-T' 'snapshot'*" => Process::result('{"name":"shop","error":"the page did not load"}'),
    ]);
    $capture = fn () => app(Router::class)->snapshots([['slug' => 'shop', 'url' => 'http://shop.localhost', 'forwards' => []]]);

    $captures
        ? expect($capture())->toBe(['shop' => 'the page did not load'])
        : expect($capture)->toThrow(DockyardException::class, 'no space left on device');

    $removal = fn (PendingProcess $p) => in_array('prune', (array) $p->command, true);
    $captures ? Process::assertRan($removal) : Process::assertDidntRun($removal);
})->with([
    'the build fails' => ["*'build' 'snapshot'*", false],
    'the removal fails' => ["*'image' 'prune'*", true],
]);

test('a project that finds the router started while it waited leaves it alone', function () {
    $running = json_encode(['ID' => '1', 'Names' => 'dockyard-caddy', 'State' => 'running', 'ComposeProject' => 'dockyard', 'ComposeService' => 'caddy']);
    $this->fakeDocker(results: ["*'ps' '-a'*" => Process::sequence()->push(Process::result())->push(Process::result($running))]);

    app(Router::class)->ensureRunning();

    $this->assertComposeDidntRun('dockyard', 'up');
    expect(app(Paths::class)->routerStartLock())->toBeFile();
});

test('a project gives up when another one still starts the router after the wait', function () {
    $this->fakeDocker();
    $other = FileLock::acquire(app(Paths::class)->routerStartLock());
    Sleep::fake();
    Sleep::whenFakingSleep(fn () => $this->travel(1)->hours());

    expect(fn () => app(Router::class)->ensureRunning())
        ->toThrow(DockyardException::class, Operations::busy()->english());

    $this->assertComposeDidntRun('dockyard', 'up');
    $other?->release();
});

test('a project that finds the router started after the wait leaves it alone', function () {
    $running = json_encode(['ID' => '1', 'Names' => 'dockyard-caddy', 'State' => 'running', 'ComposeProject' => 'dockyard', 'ComposeService' => 'caddy']);
    $this->fakeDocker(results: ["*'ps' '-a'*" => Process::sequence()->push(Process::result())->push(Process::result($running))]);
    $other = FileLock::acquire(app(Paths::class)->routerStartLock());
    Sleep::fake();
    Sleep::whenFakingSleep(fn () => $this->travel(1)->hours());

    app(Router::class)->ensureRunning();

    $this->assertComposeDidntRun('dockyard', 'up');
    $other?->release();
});

test('the capture container runs without root and mounts nothing from the mac', function () {
    $this->fakeDocker(results: ["*'-T' 'snapshot'*" => Process::result(json_encode(['name' => 'shop', 'image' => base64_encode("\xFF\xD8\xFF\xE0 a jpeg")])."\n", 'Captured http://shop.localhost (HTTP 200)')]);
    $this->linked('shop');
    Http::fake(['*' => Http::response('<h1>Shop</h1>')]);

    $this->artisan('dockyard:snapshot', ['slug' => 'shop'])->assertSuccessful();

    $service = Yaml::parseFile(app(Paths::class)->routerCompose())['services']['snapshot'];
    expect($service)->toMatchArray([
        'user' => 'pwuser',
        'read_only' => true,
        'cap_drop' => ['ALL'],
        'security_opt' => ['no-new-privileges:true'],
        'tmpfs' => ['/tmp'],
    ]);
    // A mounted script keeps the 0600 of Dockyard's files, which pwuser
    // may not be able to read: it is copied into the image instead.
    expect($service)->not->toHaveKey('volumes');
    expect(file_get_contents(app(Paths::class)->snapshotDockerfile()))->toContain("COPY --chmod=0644 snapshot/snapshot.mjs ./\n");
    expect(app(Paths::class)->routerSnapshot('snapshot.mjs'))->toBeFile();
});
