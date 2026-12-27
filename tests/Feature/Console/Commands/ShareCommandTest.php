<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Sharing\ShareProvider;
use App\Models\Project;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    $this->fakeDocker();
    $this->project = $this->shareableProject();
    $this->fakeDocker(['shop' => ['web' => 'running'], 'dockyard' => ['caddy' => 'running']], $this->sharePrograms());
});

test('share asks which services to share and, with both tunnels installed, who opens it', function () {
    $this->installTunnel(ShareProvider::Cloudflare);
    $this->installTunnel(ShareProvider::Ngrok);

    $this->artisan('dockyard:share', ['slug' => 'shop'])
        ->expectsQuestion('Which services of shop do you want to share?', ['web', 'admin'])
        ->expectsQuestion('Who opens the tunnel?', 'cloudflare')
        ->expectsOutputToContain('https://calm-river.trycloudflare.com/_dockyard/admin/')
        ->expectsOutputToContain('Anyone with the address can open it')
        ->assertSuccessful();
});

test('with one tunnel installed share uses it without asking', function () {
    $this->installTunnel(ShareProvider::Cloudflare);

    $this->artisan('dockyard:share', ['slug' => 'shop', '--service' => ['web']])
        ->expectsOutputToContain('shop is shared at https://calm-river.trycloudflare.com')
        ->assertSuccessful();
});

test('without a tunnel share says where to install one', function () {
    $this->artisan('dockyard:share', ['slug' => 'shop', '--service' => ['web']])
        ->expectsOutputToContain('There is no tunnel to share with.')
        ->assertFailed();
});

test('share takes the services and the provider as options', function () {
    $this->installTunnel(ShareProvider::Cloudflare);

    $this->artisan('dockyard:share', ['slug' => 'shop', '--service' => ['admin'], '--provider' => 'cloudflare'])
        ->expectsOutputToContain('shop is shared at https://calm-river.trycloudflare.com')
        ->assertSuccessful();
});

test('share asks for the authtoken the first time ngrok is used', function () {
    $this->installTunnel(ShareProvider::Ngrok);
    $this->fakeDocker(['shop' => ['web' => 'running'], 'dockyard' => ['caddy' => 'running']], $this->sharePrograms($this::NGROK_LOG));

    $this->artisan('dockyard:share', ['slug' => 'shop', '--service' => ['web'], '--provider' => 'ngrok'])
        ->expectsQuestion('Authtoken of your ngrok account', $this::NGROK_TOKEN)
        ->expectsOutputToContain('https://calm-river.ngrok-free.dev')
        ->assertSuccessful();
});

test('share refuses an unknown provider', function () {
    $this->artisan('dockyard:share', ['slug' => 'shop', '--service' => ['web'], '--provider' => 'other'])
        ->expectsOutputToContain('Unknown provider [other]. Use cloudflare or ngrok.')
        ->assertFailed();
});

test('share login keeps the authtoken without showing it', function () {
    $this->artisan('dockyard:share', ['action' => 'login'])
        ->expectsQuestion('Authtoken of your ngrok account', $this::NGROK_TOKEN)
        ->doesntExpectOutputToContain($this::NGROK_TOKEN)
        ->assertSuccessful();

    expect(app(Dockyard::class)->hasNgrokToken(Project::findBySlugOrFail('shop')))->toBeTrue();
});

test('share login needs a terminal', function () {
    $this->host->shouldReceive('stdinIsTerminal')->andReturn(false);

    $this->artisan('dockyard:share', ['action' => 'login'])
        ->expectsOutputToContain('asks for the authtoken in a terminal')
        ->assertFailed();
});

test('share status prints the share as json', function () {
    $this->shared(hosts: ['admin']);

    $this->artisan('dockyard:share', ['action' => 'status', 'slug' => 'shop', '--json' => true])
        ->expectsOutputToContain('"url": "https://calm-river.trycloudflare.com"')
        ->assertSuccessful();
});

test('share stop ends the share', function () {
    $this->shared();
    $this->expectTunnelEnds();

    $this->artisan('dockyard:share', ['action' => 'stop', 'slug' => 'shop'])->assertSuccessful();

    expect(app(Dockyard::class)->currentShare($this->project))->toBeNull();
});
