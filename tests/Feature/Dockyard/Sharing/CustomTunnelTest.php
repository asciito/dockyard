<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Sharing\Tunnel;
use App\Dockyard\Support\Paths;
use App\Models\Project;
use Illuminate\Support\Sleep;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    Sleep::fake();
    $this->fakeDocker();
    $this->shareableProject();
    $this->installTunnel(ShareProvider::Cloudflare);
    $this->installTunnel(ShareProvider::Ngrok);
});

test('the ngrok settings of a project join what dockyard needs', function () {
    $this->fakeDocker(results: $this->sharePrograms($this::NGROK_LOG));
    file_put_contents(app(Dockyard::class)->editableTunnel('shop', ShareProvider::Ngrok), <<<'YAML'
        agent:
          connect_url: connect.example.com:443
        endpoints:
          - url: https://shop.example.com
            traffic_policy:
              on_http_request:
                - actions:
                    - type: basic-auth
                      config: { credentials: ["demo:secret"] }
            upstream:
              protocol: http1
        YAML);

    app(Tunnel::class)->open(ShareProvider::Ngrok, 'shop', 49200, $this::NGROK_TOKEN);

    expect(Yaml::parseFile(app(Paths::class)->shareTunnel('shop')))->toEqual([
        'version' => 3,
        'agent' => [
            'authtoken' => $this::NGROK_TOKEN,
            'web_addr' => false,
            'connect_url' => 'connect.example.com:443',
            'log' => 'stdout',
            'log_format' => 'json',
        ],
        'endpoints' => [[
            'name' => 'dockyard',
            'url' => 'https://shop.example.com',
            'traffic_policy' => ['on_http_request' => [['actions' => [['type' => 'basic-auth', 'config' => ['credentials' => ['demo:secret']]]]]]],
            'upstream' => ['protocol' => 'http1', 'url' => 'http://127.0.0.1:49200'],
        ]],
    ]);
});

test('the cloudflare settings of a project reach cloudflared', function () {
    $this->fakeDocker(results: $this->sharePrograms());
    file_put_contents(app(Dockyard::class)->editableTunnel('shop', ShareProvider::Cloudflare), "protocol: http2\n");

    app(Tunnel::class)->open(ShareProvider::Cloudflare, 'shop', 49200);

    expect(Yaml::parseFile(app(Paths::class)->shareTunnel('shop')))->toBe(['no-autoupdate' => true, 'protocol' => 'http2']);
});

test('the untouched template changes nothing, and what the user wrote is kept', function (ShareProvider $provider) {
    $dockyard = app(Dockyard::class);
    $file = $dockyard->editableTunnel('shop', $provider);
    $dockyard->saveNgrokToken($this::NGROK_TOKEN);

    $dockyard->assertCanShare(Project::findBySlugOrFail('shop'), $provider, ['web']);
    expect(Yaml::parseFile($file))->toBeNull();

    file_put_contents($file, "# mine\n");
    expect(file_get_contents($dockyard->editableTunnel('shop', $provider)))->toBe("# mine\n");
})->with(ShareProvider::cases());

test('the example of the template works once uncommented', function (ShareProvider $provider, string $from) {
    $dockyard = app(Dockyard::class);
    $file = $dockyard->editableTunnel('shop', $provider);
    $dockyard->saveNgrokToken($this::NGROK_TOKEN);
    $example = strstr((string) file_get_contents($file), "# {$from}");
    file_put_contents($file, preg_replace('/^# /m', '', (string) $example));

    $dockyard->assertCanShare(Project::findBySlugOrFail('shop'), $provider, ['web']);

    expect(Yaml::parseFile($file))->toHaveKey(rtrim($from, ':'));
})->with([
    'cloudflare' => [ShareProvider::Cloudflare, 'protocol:'],
    'ngrok' => [ShareProvider::Ngrok, 'endpoints:'],
]);

test('settings that would break the share are refused before anything starts', function (ShareProvider $provider, string $yaml, string $reason) {
    $dockyard = app(Dockyard::class);
    $dockyard->saveNgrokToken($this::NGROK_TOKEN);
    file_put_contents($dockyard->editableTunnel('shop', $provider), $yaml);

    expect(fn () => $dockyard->assertCanShare(Project::findBySlugOrFail('shop'), $provider, ['web']))
        ->toThrow(DockyardException::class, $reason);
})->with([
    'not yaml' => [ShareProvider::Ngrok, "agent: [\n", 'is not valid'],
    'not a mapping' => [ShareProvider::Cloudflare, 'http2', 'it does not have the format of cloudflared'],
    'an endpoint outside a list' => [ShareProvider::Ngrok, "endpoints:\n  url: https://shop.example.com\n", 'it does not have the format of ngrok'],
    'two endpoints' => [ShareProvider::Ngrok, "endpoints:\n  - url: https://a.example.com\n  - url: https://b.example.com\n", 'only one endpoint'],
    'another upstream' => [ShareProvider::Ngrok, "endpoints:\n  - upstream: { url: 'http://127.0.0.1:80' }\n", 'endpoints.upstream.url cannot be set'],
    'a tunnel of an account' => [ShareProvider::Cloudflare, "tunnel: my-tunnel\n", 'tunnel cannot be set'],
]);

test('an error in the file does not repeat its credentials', function () {
    $dockyard = app(Dockyard::class);
    file_put_contents($dockyard->editableTunnel('shop', ShareProvider::Ngrok), "agent:\n  authtoken: \"".$this::NGROK_TOKEN."\n");

    try {
        $dockyard->assertCanShare(Project::findBySlugOrFail('shop'), ShareProvider::Ngrok, ['web']);
        $this->fail('The settings should be refused.');
    } catch (DockyardException $e) {
        expect($e->getMessage())->toContain('is not valid')->not->toContain($this::NGROK_TOKEN);
    }
});

test('a project can use the authtoken of another account', function () {
    $this->fakeDocker(results: $this->sharePrograms($this::NGROK_LOG));
    $dockyard = app(Dockyard::class);
    file_put_contents($dockyard->editableTunnel('shop', ShareProvider::Ngrok), "agent:\n  authtoken: ".$this::NGROK_TOKEN."\n");

    $dockyard->assertCanShare(Project::findBySlugOrFail('shop'), ShareProvider::Ngrok, ['web']);
    app(Tunnel::class)->open(ShareProvider::Ngrok, 'shop', 49200);

    expect(Yaml::parseFile(app(Paths::class)->shareTunnel('shop'))['agent']['authtoken'])->toBe($this::NGROK_TOKEN);
});

test('the settings follow a renamed project and go with a removed one', function () {
    $dockyard = app(Dockyard::class);
    file_put_contents($dockyard->editableTunnel('shop', ShareProvider::Ngrok), "agent:\n  web_addr: 127.0.0.1:4040\n");

    $dockyard->rename('shop', 'Store');

    $file = $dockyard->customTunnelPath('store', ShareProvider::Ngrok);
    expect($file)->toBeFile()
        ->and($dockyard->customTunnelPath('shop', ShareProvider::Ngrok))->not->toBeFile();

    $dockyard->unlink('store');

    expect($file)->not->toBeFile();
});
