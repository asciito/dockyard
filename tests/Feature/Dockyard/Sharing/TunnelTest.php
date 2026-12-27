<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Sharing\Tunnel;
use App\Dockyard\Support\Paths;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    Sleep::fake();
});

/**
 * Whether $process starts $program in the background with $arguments.
 *
 * @param  list<string>  $arguments
 */
function startsTunnel(PendingProcess $process, string $program, array $arguments): bool
{
    return is_array($process->command) && array_slice($process->command, 5) === [$program, ...$arguments];
}

test('cloudflared opens a tunnel to the gateway with a configuration of its own', function () {
    $this->installTunnel(ShareProvider::Cloudflare);
    $this->fakeDocker(results: $this->sharePrograms());

    $url = app(Tunnel::class)->open(ShareProvider::Cloudflare, 'shop', 49200);

    $config = app(Paths::class)->shareTunnel('shop');
    expect($url)->toBe('https://calm-river.trycloudflare.com')
        ->and(Yaml::parseFile($config))->toBe(['no-autoupdate' => true]);
    Process::assertRan(fn (PendingProcess $process) => startsTunnel($process, "{$this->homebrewPrefix}/bin/cloudflared", ['tunnel', '--config', $config, '--url', 'http://127.0.0.1:49200']));
});

test('ngrok starts the endpoint of its configuration file, with the authtoken only there', function () {
    $this->installTunnel(ShareProvider::Ngrok);
    $this->fakeDocker(results: $this->sharePrograms($this::NGROK_LOG));

    $url = app(Tunnel::class)->open(ShareProvider::Ngrok, 'shop', 49200, $this::NGROK_TOKEN);

    $config = app(Paths::class)->shareTunnel('shop');
    $yaml = Yaml::parseFile($config);
    expect($url)->toBe('https://calm-river.ngrok-free.dev')
        ->and($yaml['version'])->toBe(3)
        ->and($yaml['agent']['authtoken'])->toBe($this::NGROK_TOKEN)
        ->and($yaml['endpoints'])->toBe([['name' => 'dockyard', 'upstream' => ['url' => 'http://127.0.0.1:49200']]])
        ->and(fileperms($config) & 0777)->toBe(0600);
    Process::assertRan(fn (PendingProcess $process) => startsTunnel($process, "{$this->homebrewPrefix}/bin/ngrok", ['start', '--all', '--config', $config]));
});

test('an address that does not take requests yet is not given', function () {
    $this->installTunnel(ShareProvider::Cloudflare);
    $this->fakeDocker(results: $this->sharePrograms("https://calm-river.trycloudflare.com\n"));

    expect(fn () => app(Tunnel::class)->open(ShareProvider::Cloudflare, 'shop', 49200))
        ->toThrow(DockyardException::class, 'Cloudflare Tunnel could not open the tunnel');
});

test('a tunnel that ends says why, without the authtoken', function () {
    $this->installTunnel(ShareProvider::Ngrok);
    $this->fakeDocker(results: $this->sharePrograms('authentication failed: '.$this::NGROK_TOKEN.' is not valid'));
    $this->host->shouldReceive('isRunning')->with(4242)->andReturn(false);

    try {
        app(Tunnel::class)->open(ShareProvider::Ngrok, 'shop', 49200, $this::NGROK_TOKEN);
        $this->fail('The tunnel should not open.');
    } catch (DockyardException $e) {
        expect($e->getMessage())->toContain('authentication failed')->not->toContain($this::NGROK_TOKEN);
    }
});

test('a tunnel whose program is missing is refused', function () {
    expect(fn () => app(Tunnel::class)->open(ShareProvider::Ngrok, 'shop', 49200, $this::NGROK_TOKEN))
        ->toThrow(DockyardException::class, 'ngrok is not installed.');
});
