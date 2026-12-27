<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Sharing\ShareableService;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Warnings;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

const RUNNING_SHOP = ['shop' => ['web' => 'running'], 'dockyard' => ['caddy' => 'running']];

beforeEach(function () {
    Sleep::fake();
    $this->fakeDocker();
    $this->project = $this->shareableProject();
});

test('only the services a browser reaches can be shared, the web one first', function () {
    $services = app(Dockyard::class)->shareableServices($this->project);

    expect($services)->toEqualCanonicalizing([
        new ShareableService('web', true, false, null),
        new ShareableService('admin', false, false, 'admin'),
        new ShareableService('vite', false, true, null),
        new ShareableService('storybook', false, true, null),
    ])->and($services[0]->name)->toBe('web');
});

test('every service but a second vite server is suggested', function () {
    $suggested = app(Dockyard::class)->suggestedShare($this->project);

    expect($suggested)->toHaveCount(3)->toContain('web', 'admin')
        ->and(array_intersect($suggested, ['vite', 'storybook']))->toHaveCount(1);
});

test('what cannot be shared is refused', function (ShareProvider $provider, array $services, string $reason) {
    $this->installTunnel($provider);

    expect(fn () => app(Dockyard::class)->assertCanShare($this->project, $provider, $services))
        ->toThrow(DockyardException::class, $reason);
})->with([
    'a database' => [ShareProvider::Cloudflare, ['web', 'db'], '[db] cannot be shared'],
    'two vite servers' => [ShareProvider::Cloudflare, ['vite', 'storybook'], 'Only one Vite server fits in one address.'],
    'ngrok without its authtoken' => [ShareProvider::Ngrok, ['web'], 'ngrok needs the authtoken of your account.'],
]);

test('sharing gives one address for the chosen services and leaves out the rest', function () {
    $this->installTunnel(ShareProvider::Cloudflare);
    $this->fakeDocker(RUNNING_SHOP, $this->sharePrograms());

    $share = app(Dockyard::class)->share('shop', ShareProvider::Cloudflare, ['admin', 'vite']);

    $gateway = file_get_contents(app(Paths::class)->shareGateway('shop'));
    expect($share->url)->toBe('https://calm-river.trycloudflare.com')
        ->and($share->services)->toEqualCanonicalizing(['web', 'admin', 'vite'])
        ->and($share->hostUrl('admin'))->toBe('https://calm-river.trycloudflare.com/_dockyard/admin/')
        ->and($gateway)->toContain('location ^~ /_dockyard/admin/', 'http://shop-vite:5173')
        ->and($gateway)->not->toContain('storybook');
    $this->assertComposeRan('dockyard-share-shop', ['up', '-d', '--quiet-pull', '--force-recreate', '--remove-orphans']);
});

test('a tunnel that is not installed is refused, and nothing is installed', function () {
    installHomebrew($this->homebrewPrefix);
    $this->fakeDocker(RUNNING_SHOP);

    expect(fn () => app(Dockyard::class)->share('shop', ShareProvider::Cloudflare, ['web']))
        ->toThrow(DockyardException::class, 'Cloudflare Tunnel is not installed.');

    Process::assertDidntRun("'{$this->homebrewPrefix}/bin/brew' *");
});

test('a stopped project is not shared', function () {
    $this->installTunnel(ShareProvider::Cloudflare);

    expect(fn () => app(Dockyard::class)->share('shop', ShareProvider::Cloudflare, ['web']))
        ->toThrow(DockyardException::class, 'Start it before you share it.');
    $this->assertComposeDidntRun('dockyard-share-shop');
});

test('when the tunnel does not open nothing stays shared', function () {
    $this->installTunnel(ShareProvider::Cloudflare);
    $this->fakeDocker(RUNNING_SHOP, $this->sharePrograms('failed to request quick Tunnel'));
    $this->host->shouldReceive('isRunning')->with(4242)->andReturn(false);

    expect(fn () => app(Dockyard::class)->share('shop', ShareProvider::Cloudflare, ['web']))
        ->toThrow(DockyardException::class, 'failed to request quick Tunnel');

    $this->assertComposeRan('dockyard-share-shop', ['down', '--remove-orphans', '--timeout', '2']);
    expect(app(Paths::class)->share('shop'))->not->toBeDirectory();
});

test('a project is shared while its tunnel runs', function () {
    $this->shared(hosts: ['admin']);
    expect(app(Dockyard::class)->currentShare($this->project)->hosts)->toBe(['admin']);

    $this->endTunnel();

    expect(app(Dockyard::class)->currentShare($this->project))->toBeNull();
});

test('what takes a project down also ends its share', function (Closure $action) {
    $this->shared();
    $this->expectTunnelEnds();

    $action(app(Dockyard::class));

    expect(app(Paths::class)->share('shop'))->not->toBeDirectory()
        ->and(app(Paths::class)->shareState('shop'))->not->toBeFile();
})->with([
    'stop sharing' => fn (Dockyard $dockyard) => $dockyard->stopSharing('shop'),
    'stop' => fn (Dockyard $dockyard) => $dockyard->stop('shop'),
    'unlink' => fn (Dockyard $dockyard) => $dockyard->unlink('shop'),
    'rename' => fn (Dockyard $dockyard) => $dockyard->rename('shop', 'store'),
    'teardown' => fn (Dockyard $dockyard) => $dockyard->teardown(),
]);

test('an interrupted share leaves no tunnel or authtoken behind', function () {
    $this->shared();
    file_put_contents(app(Paths::class)->shareTunnel('shop'), 'authtoken: secret');
    $this->expectTunnelEnds();

    app(Dockyard::class)->abandonShare('shop');

    expect(app(Dockyard::class)->currentShare($this->project))->toBeNull()
        ->and(app(Paths::class)->shareTunnel('shop'))->not->toBeFile();
});

test('restarting a project keeps it shared', function () {
    $this->shared();
    $this->host->shouldReceive('terminate')->never();

    app(Dockyard::class)->restart('shop');

    expect(app(Dockyard::class)->currentShare($this->project))->not->toBeNull();
});

test('changing https ends the share and says so', function () {
    $this->project->update(['https' => true]);
    $this->shared();
    $this->expectTunnelEnds();

    app(Dockyard::class)->unsecure('shop');

    expect(app(Dockyard::class)->currentShare($this->project))->toBeNull()
        ->and(collect(app(Warnings::class)->pull())->map->english()->implode(' '))->toContain('shop is not shared any more');
});

test('the authtoken does not stay when docker cannot remove the gateway', function () {
    $this->shared();
    $paths = app(Paths::class);
    file_put_contents($paths->shareCompose('shop'), 'services: {}');
    file_put_contents($paths->shareTunnel('shop'), 'authtoken: secret');
    $this->fakeDocker(results: ["*'version' '--format'*" => Process::result(exitCode: 1)]);
    $this->expectTunnelEnds();

    app(Dockyard::class)->stopSharing('shop');

    expect($paths->shareTunnel('shop'))->not->toBeFile()
        ->and($paths->shareCompose('shop'))->toBeFile();
});
