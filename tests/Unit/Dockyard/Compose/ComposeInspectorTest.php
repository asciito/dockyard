<?php

use App\Dockyard\Compose\ComposeInspector;

beforeEach(function () {
    $this->inspector = new ComposeInspector('dockyard');
});

test('a folder without a compose file is not valid', function () {
    $report = $this->inspector->inspect($this->projectFolder('app', ['index.php' => '']));

    expect($report->isValid())->toBeFalse();
    expect($report->file)->toBeNull();
});

test('a compose without the shared network is valid', function () {
    $report = $this->inspector->inspect($this->projectFolder('a', ['compose.yaml' => "services:\n  web:\n    image: nginx\n    ports: ['8080:80']\n"]));

    expect($report->isValid())->toBeTrue();
    expect($report->suggestedService)->toBe('web');
    expect($report->suggestedPort)->toBe(80);
    expect($report->networkKey)->toBeNull();
});

test('host labels declare extra subdomains', function () {
    $compose = <<<'YAML'
services:
  vite:
    image: node
    labels:
      dockyard.host: vite
      dockyard.port: "5173"
    networks:
      dockyard:
        aliases: [shop-vite]
  app:
    image: php
    expose: ["80"]
    networks:
      dockyard:
        aliases: [shop]
  mailpit:
    image: axllent/mailpit
    labels: ["dockyard.host=mail", "dockyard.port=8025"]
  docs:
    image: nginx
    labels:
      dockyard.host: "docs.v1"
    networks: [dockyard]
networks:
  dockyard:
    external: true
YAML;

    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => $compose]));

    expect($report->isValid())->toBeTrue();
    expect($report->suggestedService)->toBe('app');
    expect($report->routes)->toBe(['vite' => ['service' => 'vite', 'port' => 5173], 'mail' => ['service' => 'mailpit', 'port' => 8025]]);
    expect($report->upstreamHost('shop', 'mailpit'))->toBe('shop-mail');
    expect($report->routeUpstreams('shop'))->toBe(['vite' => ['service' => 'vite', 'upstream' => 'shop-vite:5173'], 'mail' => ['service' => 'mailpit', 'upstream' => 'shop-mail:8025']]);
    expect(array_filter(inEnglish($report->warnings), fn (string $warning) => str_contains($warning, '`docs` must be a single DNS label')))->not->toBeEmpty();
});

test('a routable compose suggests its web service and exposed port as upstream', function () {
    $report = $this->inspector->inspect($this->projectFolder('app', ['docker-compose.yml' => $this->routableCompose('web', 8000, 'app')]));

    expect($report->isValid())->toBeTrue();
    expect($report->serviceNames())->toBe(['web', 'db']);
    expect($report->suggestedService)->toBe('web');
    expect($report->suggestedPort)->toBe(8000);
    expect($report->upstreamHost('app', 'web'))->toBe('app');
    expect($report->warnings)->toBe([]);
});

test('dockyard labels win over the usual names and published ports are parsed', function () {
    $compose = <<<'YAML'
services:
  nginx:
    image: nginx
    ports: ["127.0.0.1:8080:80/tcp"]
    networks: [shared]
  api:
    image: node
    ports: [{ target: 3000, published: 3000 }]
    labels: ["dockyard.service=true", "dockyard.port=3001"]
    networks: [shared]
networks:
  shared:
    name: dockyard
    external: true
YAML;

    $report = $this->inspector->inspect($this->projectFolder('app', ['compose.yml' => $compose]));

    expect($report->isValid())->toBeTrue(implode(', ', $report->errors));
    expect($report->suggestedService)->toBe('api');
    expect($report->suggestedPort)->toBe(3001);
    expect($report->services['nginx']['ports'])->toBe([80]);
    expect($report->upstreamHost('app', 'api'))->toBe('app');
    expect($report->networkKey)->toBe('shared');
});

test('ports outside 1 to 65535 are ignored', function () {
    $compose = <<<'YAML'
services:
  web:
    image: nginx
    expose: ["70000", "0", "3000-3005"]
    ports: ["1-4000000000:80", "9000-8000:81", "99999:82", "8080:80", { target: 123456, published: 8081 }]
YAML;

    $report = $this->inspector->inspect($this->projectFolder('app', ['compose.yml' => $compose]));

    expect($report->isValid())->toBeTrue(implode(', ', $report->errors));
    expect($report->services['web']['ports'])->toBe([3000, 80, 81, 82]);
    expect(array_column($report->services['web']['mappings'], 'published'))->toBe([[], [], [], [8080], [8081]]);
});

test('a port label outside 1 to 65535 makes the compose invalid', function (string $port) {
    $compose = "services:\n  web:\n    image: nginx\n    expose: ['80']\n    labels:\n      dockyard.port: '{$port}'\n";

    $report = $this->inspector->inspect($this->projectFolder('app', ['compose.yml' => $compose]));

    expect(inEnglish($report->errors))->toBe(['The `dockyard.port` label of `web` must be a port between 1 and 65535.']);
})->with(['too high' => '99999', 'zero' => '0', 'not a number' => 'http']);

test('the files of a folder are merged as compose merges them', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services:\n  web:\n    image: nginx\n    ports: ['8080:80']\n    labels:\n      dockyard.port: '80'\n",
        'compose.override.yml' => "services:\n  web:\n    ports: ['8443:443']\n    labels:\n      dockyard.host: www\n  admin:\n    image: adminer\n    expose: ['8080']\n    labels:\n      dockyard.host: admin\n",
    ]);

    $report = $this->inspector->inspect($path);

    expect($report->file)->toBe("{$path}/compose.yaml")
        ->and($report->serviceNames())->toBe(['web', 'admin'])
        ->and($report->services['web']['ports'])->toBe([80, 443])
        ->and($report->services['web']['label_port'])->toBe(80)
        ->and($report->routes)->toBe(['admin' => ['service' => 'admin', 'port' => 8080]]);
});

test('an override file replaces with !override and removes with !reset', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services:\n  web:\n    image: nginx\n    ports: ['8080:80']\n    expose: ['9000']\n    labels:\n      dockyard.port: '80'\n",
        'compose.override.yml' => "services:\n  web:\n    ports: !override ['8443:443']\n    expose: !reset []\n    labels: !override\n      dockyard.host: www\n",
    ]);

    $report = $this->inspector->inspect($path);

    expect($report->isValid())->toBeTrue()
        ->and($report->services['web']['ports'])->toBe([443])
        ->and($report->services['web']['mappings'])->toBe([['published' => [8443], 'targets' => [443], 'host_ip' => null]])
        ->and($report->services['web']['label_port'])->toBeNull()
        ->and($report->services['web']['label_host'])->toBe('www')
        ->and($report->raw['services']['web'])->not->toHaveKey('expose');
});

test('a single compose file with !override and !reset is read as its values', function () {
    $compose = "services:\n  web:\n    image: nginx\n    ports: !override ['8080:80']\n    expose: !reset []\n";

    $path = $this->projectFolder('shop', ['index.php' => '']);

    $report = $this->inspector->inspectContents($path, "{$path}/compose.yaml", $compose);

    expect($report->isValid())->toBeTrue()
        ->and($report->services['web']['ports'])->toBe([80])
        ->and($report->raw['services']['web'])->not->toHaveKey('expose');
});

test('an override file that is not valid yaml names the file', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services:\n  web:\n    image: nginx\n",
        'compose.override.yaml' => "services: [unclosed\n",
    ]);

    $report = $this->inspector->inspect($path);

    expect($report->isValid())->toBeFalse()
        ->and($report->errors[0]->english())->toStartWith('In compose.override.yaml: The compose file is not valid YAML');
});

test('the project override adds, changes and removes services of the compose file', function () {
    $path = $this->projectFolder('shop', [
        'compose.yaml' => "services:\n  web:\n    image: nginx\n    expose: ['80']\n  queue:\n    image: php\n",
        'compose.dockyard.yml' => "services:\n  web:\n    image: caddy\n  queue: !reset null\n  search:\n    image: meilisearch\n    expose: ['7700']\n    labels:\n      dockyard.host: search\n",
    ]);

    $report = $this->inspector->inspect($path);

    expect($report->file)->toBe("{$path}/compose.yaml")
        ->and($report->serviceNames())->toBe(['web', 'search'])
        ->and($report->services['web']['image'])->toBe('caddy')
        ->and($report->routes)->toBe(['search' => ['service' => 'search', 'port' => 7700]]);
});

test('a compose file not written yet is read with the project override on top', function () {
    $path = $this->projectFolder('shop', ['compose.dockyard.yml' => "services:\n  search:\n    image: meilisearch\n"]);

    $report = $this->inspector->inspectContents($path, '/elsewhere/shop.yml', "services:\n  web:\n    image: nginx\n");

    expect($report->file)->toBe('/elsewhere/shop.yml')
        ->and($report->serviceNames())->toBe(['web', 'search']);
});

test('a project override that is not valid yaml names the file', function () {
    $path = $this->projectFolder('shop', ['compose.dockyard.yml' => "services: [unclosed\n"]);

    $report = $this->inspector->inspectContents($path, '/elsewhere/shop.yml', "services:\n  web:\n    image: nginx\n");

    expect($report->isValid())->toBeFalse()
        ->and($report->errors[0]->english())->toStartWith('In compose.dockyard.yml: The compose file is not valid YAML');
});

test('a service with network_mode is never routed', function () {
    $compose = <<<'YAML'
services:
  vpn:
    image: wireguard
    ports: ['80:80']
  web:
    image: nginx
    network_mode: "service:vpn"
    labels:
      dockyard.host: www
  vite:
    image: node
    network_mode: host
    labels:
      dockyard.vite: "true"
YAML;

    $report = $this->inspector->inspect($this->projectFolder('shop', ['compose.yaml' => $compose]));

    expect($report->suggestedService)->toBe('vpn')
        ->and($report->routes)->toBe([])
        ->and($report->services['web']['network_mode'])->toBe('service:vpn')
        ->and(array_map(fn ($warning) => $warning->english(), $report->warnings))->toBe([
            '`web` uses `network_mode: service:vpn`, so it cannot join the shared network and Dockyard cannot route to it. Route to the service whose network it uses, or remove `network_mode`.',
            '`vite` uses `network_mode: host`, so it cannot join the shared network and Dockyard cannot route to it. Route to the service whose network it uses, or remove `network_mode`.',
        ]);
});

test('a service name that compose would not accept or that could be read as an option is refused', function (string $name) {
    $compose = "services:\n  web:\n    image: nginx\n    expose: ['80']\n  '{$name}':\n    image: node\n    expose: ['5173']\n    labels:\n      dockyard.host: vite\n      dockyard.vite: 'true'\n";

    $report = $this->inspector->inspect($this->projectFolder('app', ['compose.yaml' => $compose]));

    expect($report->isValid())->toBeFalse()
        ->and(inEnglish($report->errors))->toBe(["The service name `{$name}` is not valid: use letters, digits, dots, underscores and hyphens, and do not start with a hyphen."])
        ->and($report->serviceNames())->toBe(['web'])
        ->and($report->routes)->toBe([]);
})->with(['an option' => '--privileged', 'a short option' => '-T', 'a space' => 'my app', 'a slash' => 'a/b']);

test('when the only service has a refused name, only its name error is reported', function () {
    $report = $this->inspector->inspect($this->projectFolder('app', ['compose.yaml' => "services:\n  '-T':\n    image: nginx\n"]));

    expect($report->isValid())->toBeFalse()
        ->and(inEnglish($report->errors))->toBe(['The service name `-T` is not valid: use letters, digits, dots, underscores and hyphens, and do not start with a hyphen.'])
        ->and($report->serviceNames())->toBe([]);
});
