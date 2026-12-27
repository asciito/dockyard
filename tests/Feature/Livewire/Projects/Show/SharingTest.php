<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Sharing\ShareProvider;
use App\Livewire\Projects\Show;
use App\Livewire\Projects\Show\Sharing;
use App\Livewire\Projects\Show\Tab;
use App\Models\Project;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker();
    $this->shareableProject();
    $this->fakeDocker(['shop' => ['web' => 'running']], [...$this->operationLaunches(), "'open' *" => Process::result()]);
    $this->installTunnel(ShareProvider::Cloudflare);
    $this->installTunnel(ShareProvider::Ngrok);
});

test('the dialog offers the services a browser reaches', function () {
    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->call('choose')
        ->assertSet('choosing', true)
        ->assertSeeHtml('wire:key="share-service-admin"')
        ->assertSeeHtml('wire:key="share-service-vite"')
        ->assertDontSeeHtml('wire:key="share-service-db"');
});

test('the tunnel is chosen only with both installed', function () {
    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->call('choose')
        ->assertSet('provider', 'cloudflare')
        ->assertSeeHtml('wire:key="share-tunnel-cloudflare"')
        ->assertSeeHtml('wire:key="share-tunnel-ngrok"');

    unlink("{$this->homebrewPrefix}/bin/cloudflared");

    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->call('choose')
        ->assertSet('provider', 'ngrok')
        ->assertDontSeeHtml('wire:key="share-tunnel-ngrok"');
});

test('the settings of the chosen tunnel open in the editor', function () {
    $dockyard = app(Dockyard::class);
    $editor = $dockyard->editor()->value;
    $this->fakeDocker(results: ["'{$editor}' *" => Process::result()]);

    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->call('choose')
        ->set('provider', 'ngrok')
        ->call('editTunnel');

    Process::assertRan(fn (PendingProcess $process) => $process->command === [$editor, $dockyard->customTunnelPath('shop', ShareProvider::Ngrok)]);
});

test('without a tunnel the card leads to the assistant', function () {
    unlink("{$this->homebrewPrefix}/bin/cloudflared");
    unlink("{$this->homebrewPrefix}/bin/ngrok");

    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->assertSeeHtml(route('onboarding', ['step' => 'sharing']))
        ->assertDontSeeHtml('wire:click="choose"');
});

test('sharing launches the operation with the chosen services', function () {
    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->call('choose')
        ->set('services', ['web', 'admin'])
        ->call('share')
        ->assertHasNoErrors()
        ->assertSet('choosing', false)
        ->assertDispatched(Tab::OPERATION_STARTED);

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:share', '--provider=cloudflare', '--service=web', '--service=admin', '--', 'start', 'shop']);
});

test('what cannot be shared stays in the dialog', function (array $input, string $field) {
    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->call('choose')
        ->set($input)
        ->call('share')
        ->assertHasErrors($field)
        ->assertSet('choosing', true);

    $this->assertOperationNotLaunched();
})->with([
    'a database' => [['services' => ['db']], 'services'],
    'two vite servers' => [['services' => ['vite', 'storybook']], 'services'],
    'an unknown provider' => [['provider' => 'other'], 'provider'],
    'ngrok without an authtoken' => [['provider' => 'ngrok'], 'token'],
]);

test('the ngrok authtoken is saved and does not go to the operation or stay in the page', function () {
    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->call('choose')
        ->set('provider', 'ngrok')
        ->set('services', ['web'])
        ->set('token', $this::NGROK_TOKEN)
        ->call('share')
        ->assertHasNoErrors()
        ->assertSet('token', '');

    expect(app(Dockyard::class)->hasNgrokToken(Project::findBySlugOrFail('shop')))->toBeTrue();
    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:share', '--provider=ngrok', '--service=web', '--', 'start', 'shop']);
});

test('a shared project shows its addresses and can stop being shared', function () {
    $this->shared(hosts: ['admin']);

    Livewire::test(Sharing::class, ['slug' => 'shop'])
        ->assertSeeHtml('value="https://calm-river.trycloudflare.com"')
        ->assertSeeHtml('value="https://calm-river.trycloudflare.com/_dockyard/admin/"')
        ->call('stopSharing');

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:share', '--', 'stop', 'shop']);
});

test('only the addresses of the share are opened', function (?string $host, ?string $opened) {
    $this->shared(hosts: ['admin']);

    Livewire::test(Sharing::class, ['slug' => 'shop'])->call('openShare', $host);

    $opens = fn (PendingProcess $process) => is_array($process->command) && $process->command[0] === 'open';
    $opened === null
        ? Process::assertDidntRun($opens)
        : Process::assertRan(fn (PendingProcess $process) => $opens($process) && last($process->command) === $opened);
})->with([
    'the site' => [null, 'https://calm-river.trycloudflare.com'],
    'a shared subdomain' => ['admin', 'https://calm-river.trycloudflare.com/_dockyard/admin/'],
    'another subdomain' => ['../evil', null],
]);

test('the header of the page says that the project is shared', function () {
    $this->shared();

    Livewire::test(Show::class, ['slug' => 'shop'])->assertViewHas('shared', true);
});

test('a stopped project cannot be shared yet', function () {
    $this->fakeDocker();

    Livewire::test(Sharing::class, ['slug' => 'shop'])->assertSee(__('Start the project to share it.'));
});
