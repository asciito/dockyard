<?php

use App\Dockyard\Compose\ComposeInspector;
use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Compose\ComposeReport;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->inspector = new ComposeInspector('dockyard');
});

/**
 * $report as ProjectServices::configure() gives it for a project without
 * saved settings: the routing its labels ask for.
 */
function configured(ComposeReport $report): ComposeReport
{
    return $report->withConfiguration($report->routes, $report->viteServices, []);
}

test('the override refuses a report the project settings were not applied to', function () {
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => "services:\n  web:\n    image: nginx\n"]));

    expect(fn () => (new ComposeOverride('dockyard'))->render($report, 'shop', 'web', [80, 443]))
        ->toThrow(LogicException::class);
});

test('override attaches the upstream without touching the project file', function () {
    $original = "services:\n  laravel.test:\n    image: nginx\n    ports: ['80:80', '5173:5173']\n  mysql:\n    image: mysql\n    networks: [backend]\n    ports: ['443:443']\nnetworks:\n  backend: {}\n";
    $path = $this->projectFolder('shop', ['docker-compose.yml' => $original]);

    $report = $this->inspector->inspect($path);
    $override = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($report), 'shop', 'laravel.test', [80, 443]), Yaml::PARSE_CUSTOM_TAGS);

    expect(file_get_contents($path.'/docker-compose.yml'))->toBe($original);
    expect($override['networks']['dockyard'])->toBe(['name' => 'dockyard', 'external' => true]);

    // Without networks of its own, the service keeps the project's default network.
    expect($override['services']['laravel.test']['networks'])->toBe(['default' => [], 'dockyard' => ['aliases' => ['shop']]]);

    // Ports the router needs are freed; the rest are kept.
    expect($override['services']['laravel.test']['ports'])->toEqual(new TaggedValue('override', ['5173:5173']));
    expect($override['services']['mysql']['ports'])->toEqual(new TaggedValue('reset', []));
    expect($override['services']['mysql'])->not->toHaveKey('networks');
});

test('a project with ports from variables keeps its database and redis ports and frees only the router port', function () {
    $compose = <<<'YAML'
services:
  laravel.test:
    image: shop/app
    ports: ['${APP_PORT:-80}:80', '${VITE_PORT:-5173}:${VITE_PORT:-5173}']
  mysql:
    image: mysql/mysql-server:8.0
    ports: ['${FORWARD_DB_PORT:-3306}:3306']
  redis:
    image: redis:alpine
    ports: ['${FORWARD_REDIS_PORT:-6379}:6379']
YAML;
    $report = $this->inspector->inspect($this->projectFolder('shop', ['docker-compose.yml' => $compose]));
    $override = new ComposeOverride('dockyard');

    $services = Yaml::parse($override->render(configured($report), 'shop', 'laravel.test', [80, 443]), Yaml::PARSE_CUSTOM_TAGS)['services'];

    expect($services['laravel.test']['ports'])->toEqual(new TaggedValue('override', ['${VITE_PORT:-5173}:${VITE_PORT:-5173}']));
    expect($services)->not->toHaveKey('mysql')->not->toHaveKey('redis');
    expect($override->freedPorts($report, [80, 443]))->toBe(['laravel.test' => [80]]);
});

test('a host port set in the project .env is freed when the router needs it', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services:\n  web:\n    image: nginx\n    ports: ['\${APP_PORT}:80']\n",
        '.env' => "APP_PORT=80\n",
    ]);
    $report = $this->inspector->inspect($path);

    $freed = (new ComposeOverride('dockyard'))->freedPorts($report, [80, 443]);

    expect($freed)->toBe(['web' => [80]]);
});

test('vite services join the shared network and their published ports are forwarded for thumbnails', function () {
    $compose = <<<'YAML'
services:
  app:
    image: php
    labels: { dockyard.vite: "true" }
    ports: ['${VITE_PORT:-5173}:${VITE_PORT:-5173}', '6000-6001:6000-6001']
  vite:
    image: node
    networks: [front]
    labels: { dockyard.vite: "true" }
    ports: ['127.0.0.1:5174:5174', { target: 5180, published: "5181" }, '9229']
networks:
  front: {}
YAML;
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => $compose]));
    $override = new ComposeOverride('dockyard');

    $services = Yaml::parse($override->render(configured($report), 'shop', 'app', [80, 443]))['services'];

    expect($services['app']['networks'])->toBe(['default' => [], 'dockyard' => ['aliases' => ['shop', 'shop-app']]]);
    expect($services['vite']['networks'])->toBe(['dockyard' => ['aliases' => ['shop-vite']]]);
    expect($override->viteForwards($report, 'shop'))->toBe(['5173:shop-app:5173', '5174:shop-vite:5174', '5181:shop-vite:5180']);
});

test('override reuses the key of an already declared shared network', function () {
    $path = $this->projectFolder('api', ['compose.yaml' => "services:\n  web:\n    image: nginx\n    networks: [proxy]\nnetworks:\n  proxy:\n    name: dockyard\n    external: true\n"]);

    $override = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($this->inspector->inspect($path)), 'api', 'web', [80, 443]));

    expect(array_keys($override['networks']))->toBe(['proxy']);
    expect($override['services']['web']['networks'])->toBe(['proxy' => ['aliases' => ['api']]]);
});

test('services with a host label join the shared network under their own alias', function () {
    $compose = "services:\n  web:\n    image: nginx\n  mail:\n    image: axllent/mailpit\n    labels:\n      dockyard.host: mail\n      dockyard.port: \"8025\"\n";
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => $compose]));

    $services = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($report), 'shop', 'web', [80, 443]))['services'];

    expect($services['mail']['networks'])->toBe(['default' => [], 'dockyard' => ['aliases' => ['shop-mail']]]);
});

test('a chosen upstream with a host label also gets the alias the router points to', function () {
    $compose = "services:\n  web:\n    image: nginx\n  mail:\n    image: axllent/mailpit\n    labels:\n      dockyard.host: mail\n      dockyard.port: \"8025\"\n";
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => $compose]));

    $services = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($report), 'shop', 'mail', [80, 443]))['services'];

    expect($report->upstreamHost('shop', 'mail'))->toBe('shop-mail');
    expect($services['mail']['networks'])->toBe(['default' => [], 'dockyard' => ['aliases' => ['shop', 'shop-mail']]]);
});

test('aliases longer than a dns label are shortened the same way everywhere', function () {
    $slug = str_repeat('a', 60);
    $compose = "services:\n  web:\n    image: nginx\n  mail:\n    image: axllent/mailpit\n    labels:\n      dockyard.host: mail\n      dockyard.port: \"8025\"\n  vite:\n    image: node\n    labels: { dockyard.vite: \"true\" }\n    ports: ['5173:5173']\n";
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => $compose]));
    $override = new ComposeOverride('dockyard');

    $services = Yaml::parse($override->render(configured($report), $slug, 'web', [80, 443]))['services'];
    $mailAlias = $services['mail']['networks']['dockyard']['aliases'][0];
    $viteAlias = $services['vite']['networks']['dockyard']['aliases'][0];

    expect(strlen($mailAlias))->toBe(63);
    expect(strlen($viteAlias))->toBe(63);
    expect($mailAlias)->not->toBe($viteAlias);
    expect($report->routeUpstreams($slug)['mail']['upstream'])->toBe("{$mailAlias}:8025");
    expect($report->upstreamHost($slug, 'mail'))->toBe($mailAlias);
    expect($override->viteForwards($report, $slug))->toBe(["5173:{$viteAlias}:5173"]);
});

test('a service of a model compose resolved keeps its default network', function () {
    $model = ['services' => [
        'web' => ['image' => 'nginx', 'expose' => ['80'], 'networks' => ['default' => null]],
        'worker' => ['image' => 'php', 'networks' => ['backend' => null], 'labels' => ['dockyard.host' => 'jobs', 'dockyard.port' => '8080']],
    ]];
    $report = $this->inspector->inspectModel('/projects/shop', '/projects/shop/compose.yaml', $model, resolved: true);

    $services = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($report), 'shop', 'web', [80, 443]))['services'];

    expect($services['web']['networks'])->toBe(['default' => [], 'dockyard' => ['aliases' => ['shop']]])
        ->and($services['worker']['networks'])->toBe(['dockyard' => ['aliases' => ['shop-jobs']]]);
});

test('a service with network_mode gets no networks in the override', function () {
    $model = ['services' => ['web' => ['image' => 'nginx', 'network_mode' => 'host', 'labels' => ['dockyard.vite' => 'true']]]];
    $report = $this->inspector->inspectModel('/projects/shop', '/projects/shop/compose.yaml', $model);

    $override = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($report), 'shop', 'web', [80, 443]));

    expect($override['services'])->toBe([]);
});

test('a generated compose file gets its named volumes labelled, never the external ones', function () {
    $compose = "services:\n  app:\n    image: node\n    volumes: ['node_modules:/app/node_modules', 'shared:/shared']\nvolumes:\n  node_modules:\n  shared:\n    external: true\n";
    $report = $this->inspector->inspect($this->projectFolder('shop', ['docker-compose.yml' => $compose]));
    $override = new ComposeOverride('dockyard');

    $generated = Yaml::parse($override->render(configured($report), 'shop', 'app', [80, 443], generated: true), Yaml::PARSE_CUSTOM_TAGS);
    $own = Yaml::parse($override->render(configured($report), 'shop', 'app', [80, 443]), Yaml::PARSE_CUSTOM_TAGS);

    expect($generated['volumes'])->toBe(['node_modules' => ['labels' => ['dev.dockyard.generated' => 'true']]])
        ->and($own)->not->toHaveKey('volumes');
});

test('node services run as the user of this Mac once the node_modules volume is theirs', function () {
    $compose = "services:\n  vite:\n    image: node\n    labels: { dockyard.vite: 'true' }\n    volumes: ['.:/app', 'node_modules:/app/node_modules']\nvolumes:\n  node_modules:\n";
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => $compose]));
    $node = ['ids' => '501:20', 'services' => ['vite' => ['image' => 'node:24', 'command' => null]]];

    $services = Yaml::parse((new ComposeOverride('dockyard'))->render(
        configured($report), 'shop', null, [80, 443],
        tls: ['domain' => 'shop.localhost', 'cert' => '/certs/shop.pem', 'key' => '/certs/shop-key.pem'],
        generated: true,
        node: $node,
    ))['services'];

    expect($services['dockyard-node-modules'])->toBe([
        'image' => 'node:24',
        'user' => '0:0',
        'network_mode' => 'none',
        'command' => ['chown', '-R', '501:20', '/node_modules'],
        'volumes' => ['node_modules:/node_modules'],
    ])
        ->and($services['vite']['user'])->toBe('501:20')
        ->and($services['vite']['depends_on'])->toBe(['dockyard-node-modules' => ['condition' => 'service_completed_successfully']])
        ->and($services['vite']['environment'])->toMatchArray(['HOME' => '/tmp', 'APP_URL' => 'https://shop.localhost'])
        ->and($services['vite'])->not->toHaveKey('command');
});

test('a node service gets the command that works without root when its own does not', function () {
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => "services:\n  vite:\n    image: node\n"]));
    $command = ['sh', '-c', 'export PATH=/tmp:$$PATH && pnpm install'];

    $override = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($report), 'shop', null, [80, 443], node: ['ids' => '501:20', 'services' => ['vite' => ['image' => 'node', 'command' => $command]]]));

    expect($override['services']['vite']['command'])->toBe($command);
});

test('a node service looks for changes itself when the engine does not report them, unless the compose file decides', function (string $environment, bool $polls, array $expected) {
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => "services:\n  vite:\n    image: node\n    environment: {$environment}\n"]));
    $node = ['ids' => '501:20', 'services' => ['vite' => ['image' => 'node', 'command' => null]]];

    $services = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($report), 'shop', null, [80, 443], node: $node, polls: $polls))['services'];

    expect($services['vite']['environment'])->toBe(['HOME' => '/tmp', ...$expected]);
})->with([
    'not reported' => ['{}', true, ['CHOKIDAR_USEPOLLING' => '1', 'CHOKIDAR_INTERVAL' => '300']],
    'reported' => ['{}', false, []],
    'set in a map' => ['{ CHOKIDAR_USEPOLLING: "0" }', true, []],
    'set in a list' => ['["CHOKIDAR_USEPOLLING=0"]', true, []],
]);

test('the upstream is told that its site has https, unless the compose file decides', function (string $environment, bool $https, ?array $expected) {
    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => "services:\n  app:\n    image: php\n    environment: {$environment}\n  queue:\n    image: php\n"]));

    $services = Yaml::parse((new ComposeOverride('dockyard'))->render(configured($report), 'shop', 'app', [80, 443], https: $https))['services'];

    expect($services['app']['environment'] ?? null)->toBe($expected);
    expect($services)->not->toHaveKey('queue');
})->with([
    'with https' => ['{}', true, ['HTTPS' => 'on']],
    'without https' => ['{}', false, null],
    'set in the compose file' => ['{ HTTPS: "off" }', true, null],
]);
