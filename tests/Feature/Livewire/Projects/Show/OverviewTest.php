<?php

use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Livewire\Projects\Show\Overview;
use App\Livewire\Projects\Show\Tab;
use App\Models\Project;
use App\Models\ProjectService;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('finder opens the project folder itself', function () {
    $this->fakeDocker(results: ["'open' *" => Process::result()]);
    $path = $this->linked('shop')->path;

    Livewire::test(Overview::class, ['slug' => 'shop'])->call('revealProject');

    Process::assertRan(fn (PendingProcess $p) => is_array($p->command) && end($p->command) === $path && $p->command[0] === 'open');
});

test('the form starts with the stored name, web service and port', function () {
    $this->linked('shop');

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->assertSet('name', 'shop')
        ->assertSet('upstreamService', 'web')
        ->assertSet('upstreamPort', 80)
        ->assertSee('shop.localhost → shop:80');
});

test('without a web service the route says so instead of an empty host and port', function () {
    $this->linked('shop');
    ProjectService::query()->update(['is_web' => false]);

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->assertDontSee('→ —:')
        ->assertSee('shop.localhost no tiene servicio web');
});

test('each replica of a service has its own row', function () {
    $project = $this->linked('shop');
    $replica = fn (string $id) => json_encode([
        'ID' => $id, 'Names' => "{$project->composeProjectName()}-web-{$id}", 'State' => 'running',
        'ComposeProject' => $project->composeProjectName(), 'ComposeService' => 'web',
    ]);
    $this->fakeDocker(results: [$this->dockerCommand("'ps' '-a'*") => Process::result($replica('a1')."\n".$replica('b2'))]);
    app(Docker::class)->forgetCache();

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->assertSeeHtml('wire:key="container-a1"')
        ->assertSeeHtml('wire:key="container-b2"');
});

test('saving the configuration runs in the background', function () {
    $this->linked('shop');

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->set('name', 'Tienda')
        ->set('upstreamPort', 8080)
        ->call('save')
        ->assertHasNoErrors();

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:update', '--name=Tienda', '--service=web', '--port=8080', '--', 'shop']);
    expect(app(Dockyard::class)->project('shop')->name)->toBe('shop');
});

test('the display name takes as many characters as one given when adding the project', function () {
    $this->linked('shop');

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->set('name', str_repeat('a', Project::MAX_NAME_LENGTH))
        ->call('save')
        ->assertHasNoErrors()
        ->set('name', str_repeat('a', Project::MAX_NAME_LENGTH + 1))
        ->call('save')
        ->assertHasErrors(['name' => 'max']);
});

test('confirming the removal removes the project in the background', function () {
    $this->linked('shop');

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->assertSee('¿Quitar shop?')
        ->set('confirmingRemove', true)
        ->call('remove')
        ->assertSet('confirmingRemove', false)
        ->assertNoRedirect();

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:unlink', '--', 'shop']);
    $this->assertComposeDidntRun('shop', 'down');
});

test('the removal can leave the containers running', function () {
    $this->linked('shop');

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->assertSee('Dejar los contenedores en marcha')
        ->set('confirmingRemove', true)
        ->set('keepRunning', true)
        ->call('remove')
        ->assertSet('keepRunning', false);

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:unlink', '--keep-running', '--', 'shop']);
});

test('turning https off runs in the background, is announced when it ends and shows in the page header at once', function () {
    $this->linked('shop', https: true);

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->call('toggleHttps')
        ->assertDispatched(Tab::OPERATION_STARTED);

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:secure', '--off', '--', 'shop']);
    expect(app(Dockyard::class)->project('shop')->https)->toBeTrue();
    expect(app(Operations::class)->state(OperationKey::project('shop'))->notify)->toBeTrue();
});

test('a capture of the thumbnail is not an operation of the project', function () {
    $this->linked('shop');

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->call('captureThumbnail')
        ->assertNotDispatched(Tab::OPERATION_STARTED);

    $this->assertOperationLaunched(OperationKey::thumbnail('shop'), ['dockyard:snapshot', '--', 'shop']);
});

test('the tab keeps quiet once its project is gone', function () {
    $this->linked('shop');
    $component = Livewire::test(Overview::class, ['slug' => 'shop']);
    app(Dockyard::class)->unlink('shop');

    $component->call('refreshState')->assertOk();
});

test('the switch marks the project to start when dockyard opens, without an operation', function () {
    $this->linked('shop');

    $component = Livewire::test(Overview::class, ['slug' => 'shop'])
        ->call('toggleStartOnLaunch')
        ->assertNotDispatched(Tab::OPERATION_STARTED);

    expect(app(Dockyard::class)->project('shop')->start_on_launch)->toBeTrue();
    $this->assertOperationNotLaunched();

    $component->call('toggleStartOnLaunch');

    expect(app(Dockyard::class)->project('shop')->start_on_launch)->toBeFalse();
});

test('the containers say which service the user stopped, with or without a container', function (array $containers) {
    $this->fakeDocker(['shop' => $containers]);
    $this->linked('shop')->services()->where('name', 'db')->update(['stopped_by_user' => true]);

    Livewire::test(Overview::class, ['slug' => 'shop'])
        ->assertViewHas('containers', fn (array $rows) => array_column($rows, 'dot', 'service') === ['web' => 'running', 'db' => 'stopped'])
        ->assertSee('Detenido por ti');
})->with([
    'its container stopped' => [['web' => 'running', 'db' => 'exited']],
    'no container' => [['web' => 'running']],
]);

test('a service that something else stopped shows what docker says of it', function () {
    $this->fakeDocker(['shop' => ['web' => 'running', 'db' => 'exited']]);
    $this->linked('shop');

    Livewire::test(Overview::class, ['slug' => 'shop'])->assertDontSee('Detenido por ti');
});
