<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Events\StateChanged;
use App\Livewire\Projects\Show;
use App\Livewire\Projects\Show\Tab;
use App\Models\Project;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('opening the page does not wait for the container logs', function () {
    $this->linked('shop');

    Livewire::test(Show::class, ['slug' => 'shop'])->set('tab', 'logs');

    $this->assertComposeDidntRun('shop', 'logs');
});

test('the page mounts only the tab on screen', function () {
    $this->linked('shop');

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->assertSee('Enrutamiento')
        ->assertDontSee('Servicios en el compose')
        ->assertDontSee('Configuración de Caddy')
        ->set('tab', 'routing')
        ->assertSee('Configuración de Caddy')
        ->assertDontSee('Enrutamiento');
});

test('a tab in the address opens with the page', function () {
    $this->linked('shop');

    $this->get('/projects/shop?tab=compose')->assertOk()->assertSee('Servicios en el compose')->assertDontSee('Enrutamiento');
});

test('an unknown tab in the address opens the general one', function () {
    $this->linked('shop');

    $this->get('/projects/shop?tab=nope')->assertOk()->assertSee('Enrutamiento')->assertSee('shop.localhost');
});

test('the project page shows the thumbnail once it exists', function () {
    $this->linked('shop');
    file_put_contents(app(Paths::class)->thumbnail('shop'), 'jpeg-bytes');

    $this->get('/projects/shop')->assertOk()->assertSee('Vista previa')->assertSee(route('thumbnails.show', 'shop'), false);
});

test('changing the domain runs in the background and the page follows the project to its new slug', function () {
    $this->linked('shop', https: false);

    $component = Livewire::test(Show::class, ['slug' => 'shop'])
        ->call('openRename')
        ->assertSet('newName', 'shop')
        ->set('newName', 'Tienda online')
        ->assertSee('Quedará en tienda-online.localhost')
        ->call('rename')
        ->assertHasNoErrors()
        ->assertSet('renaming', false)
        ->assertNoRedirect();

    $this->assertOperationLaunched(OperationKey::project('shop'), ['dockyard:rename', '--', 'Tienda online', 'shop']);

    app(Dockyard::class)->rename('shop', 'Tienda online');

    $component->call('refreshState')->assertRedirect(route('projects.show', 'tienda-online'));
});

test('a new name takes as many characters as one given when adding the project', function () {
    $this->linked('shop', https: false);
    $long = str_repeat('Tienda online ', 20);

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->call('openRename')
        ->set('newName', mb_substr($long.'x', 0, Project::MAX_NAME_LENGTH + 1))
        ->call('rename')
        ->assertHasErrors(['newName' => 'max']);

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->call('openRename')
        ->set('newName', mb_substr($long, 0, Project::MAX_NAME_LENGTH))
        ->call('rename')
        ->assertHasNoErrors();
});

test('a refused domain keeps the dialog open with the reason on the field', function () {
    $this->linked('shop');
    $this->linked('blog');

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->call('openRename')
        ->set('newName', 'blog')
        ->call('rename')
        ->assertHasErrors(['newName'])
        ->assertSet('renaming', true)
        ->assertNoRedirect();

    expect(app(Dockyard::class)->project('shop'))->not->toBeNull();
});

test('the project page says why the last operation failed', function () {
    $this->linked('shop');
    $this->finishedOperation(OperationKey::project('shop'), false, new Message('Port 8080 is already allocated'));

    $this->get('/projects/shop')->assertOk()->assertSee('La última operación falló')->assertSee('Port 8080 is already allocated');
});

test('the project page shows the warning the last operation ended with', function () {
    $this->linked('shop');
    $this->finishedOperation(OperationKey::project('shop'), true, new Message('shop is running'), [new Message('Browsers will warn until macOS trusts the local CA.')]);

    $this->get('/projects/shop')->assertOk()
        ->assertSee('La última operación terminó con un aviso')
        ->assertSee('Browsers will warn until macOS trusts the local CA.')
        ->assertDontSee('La última operación falló');
});

test('the project page offers the settings while the local ca is not trusted', function () {
    $this->linked('shop');
    $this->installCa();
    $this->fakeDocker(results: ['*verify-cert*' => Process::result(exitCode: 1)]);
    $this->finishedOperation(OperationKey::project('shop'), true, new Message('shop is running'), [new Message('Browsers will warn until macOS trusts the local CA.')]);

    $this->get('/projects/shop')->assertOk()->assertSee('Abrir Ajustes');
});

test('the project page shows an operation in progress instead of the lifecycle actions', function (array $containers) {
    $this->fakeDocker(containers: $containers);
    $this->linked('shop');
    $this->startOperation(OperationKey::project('shop'));

    $this->get('/projects/shop')->assertOk()->assertSee('Iniciando…')->assertSee('operación en curso')
        ->assertDontSee('wire:click="start"', false)
        ->assertDontSee('wire:click="restart"', false)
        ->assertDontSee('wire:click="stop"', false);
})->with([
    'stopped' => [[]],
    'running' => [['shop' => ['web' => 'running']]],
]);

test('project page returns to the list when the project is removed elsewhere', function () {
    $this->linked('shop');
    $component = Livewire::test(Show::class, ['slug' => 'shop']);
    app(Dockyard::class)->unlink('shop');

    $component->dispatch('native:'.StateChanged::class);

    $component->assertRedirect(route('projects.index'));
});

test('an operation started in a tab shows in the header at once', function () {
    $this->linked('shop');
    $component = Livewire::test(Show::class, ['slug' => 'shop'])->assertDontSee('Emitiendo certificado…');
    $this->startOperation(OperationKey::project('shop'), OperationLabel::IssuingCertificate);

    $component->dispatch(Tab::OPERATION_STARTED)->assertSee('Emitiendo certificado…');
});

test('in the app the page polls slowly, also while an operation runs, and always checks whether the project is still there', function (bool $app, bool $running, string $poll) {
    config(['nativephp-internal.running' => $app]);
    $this->linked('shop');

    if ($running) {
        $this->startOperation(OperationKey::project('shop'));
    }

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->set('tab', 'activity')
        ->assertViewHas('poll', $poll)
        ->assertSeeHtml("wire:key=\"project-poll-{$poll}\"")
        ->assertSeeHtml("wire:poll.{$poll}=\"refreshState\"");
})->with([
    'app, idle' => [true, false, '30s'],
    'app, running' => [true, true, '30s'],
    'browser, idle' => [false, false, '6s'],
    'browser, running' => [false, true, '1500ms'],
]);

test('a request that arrives after the project is gone returns to the list instead of failing', function () {
    $this->linked('shop');
    $component = Livewire::test(Show::class, ['slug' => 'shop']);
    app(Dockyard::class)->unlink('shop');

    $component->set('tab', 'compose')->assertRedirect(route('projects.index'));
});

test('the lifecycle buttons of the project page launch their command as an operation', function (string $action, string $command) {
    $this->linked('shop');

    Livewire::test(Show::class, ['slug' => 'shop'])->call($action);

    $this->assertOperationLaunched(OperationKey::project('shop'), [$command, '--', 'shop']);
})->with([
    'start' => ['start', 'dockyard:up'],
    'stop' => ['stop', 'dockyard:down'],
    'restart' => ['restart', 'dockyard:restart'],
]);

test('the header shows the site check the supervisor published', function (array $probe, string $label, string $hint) {
    $this->fakeDocker(['shop' => ['web' => 'running']], $this->operationLaunches());
    $this->linked('shop');
    $this->travelTo('2026-12-09 10:30:00');
    $this->recordSiteChecks(['shop' => $probe]);

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->assertSee($label)
        ->assertSee($hint)
        ->assertDontSeeHtml('reachability');
})->with([
    'a rendered page' => [['reachable' => true, 'status' => 200, 'error' => null], 'Sitio accesible', 'Responde 200 desde las 10:30:00. Se vuelve a comprobar cada 30s.'],
    'an app error page' => [['reachable' => true, 'status' => 500, 'error' => null], 'La app responde 500', 'propia página de error (500) desde las 10:30:00'],
    'the router answering for the app' => [['reachable' => false, 'status' => 502, 'error' => null], 'Sin respuesta (502)', 'El router respondió 502. Desde las 10:30:00. Reintenta cada 5s.'],
    'no answer at all' => [['reachable' => false, 'status' => null, 'error' => Message::raw('cURL error 7')], 'Sin respuesta', 'cURL error 7 Desde las 10:30:00. Reintenta cada 5s.'],
]);

test('the header says the site could not be checked when the check itself failed', function () {
    $this->fakeDocker(['shop' => ['web' => 'running']], $this->operationLaunches());
    $this->linked('shop');
    $this->recordSiteChecks([], failed: ['shop']);

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->assertSee('No se pudo verificar el sitio')
        ->assertSee('Lo intenta de nuevo cada 5s.');
});

test('a site check from another day shows its day', function () {
    $this->fakeDocker(['shop' => ['web' => 'running']], $this->operationLaunches());
    $this->linked('shop');
    $this->travelTo('2026-12-08 10:30:00');
    $this->recordSiteChecks(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]]);
    $this->travelTo('2026-12-09 09:00:00');

    Livewire::test(Show::class, ['slug' => 'shop'])->assertSee('desde las 10:30:00 del 8 dic. 2026');
});

test('a running project without a published check says its site is being checked', function () {
    $this->fakeDocker(['shop' => ['web' => 'running']], $this->operationLaunches());
    $this->linked('shop');

    Livewire::test(Show::class, ['slug' => 'shop'])->assertSee('Verificando sitio');
});

test('a stopped project shows no site badge, even with a check left from before', function () {
    $this->linked('shop');
    $this->recordSiteChecks(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]]);

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->assertDontSee('Sitio accesible')
        ->assertDontSee('Verificando sitio');
});

test('a web service the user stopped does not make its site look broken', function (array $containers, string $stopped, bool $badge) {
    $this->fakeDocker(['shop' => $containers], $this->operationLaunches());
    $this->linked('shop')->services()->where('name', $stopped)->update(['stopped_by_user' => true]);
    $this->recordSiteChecks(['shop' => ['reachable' => false, 'status' => 502, 'error' => null]]);

    $page = Livewire::test(Show::class, ['slug' => 'shop']);

    $badge ? $page->assertSee('Sin respuesta (502)') : $page->assertDontSee('Sin respuesta (502)');
})->with([
    'the web service' => [['web' => 'exited', 'db' => 'running'], 'web', false],
    'another service' => [['web' => 'running', 'db' => 'exited'], 'db', true],
    'the web service, running again' => [['web' => 'running', 'db' => 'running'], 'web', true],
]);

test('the page never requests the site, neither when it renders nor when it refreshes', function () {
    Http::fake();
    $this->fakeDocker(['shop' => ['web' => 'running']], $this->operationLaunches());
    $this->linked('shop');

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->call('refreshState')
        ->dispatch('native:'.StateChanged::class);

    Http::assertNothingSent();
    $this->assertOperationNotLaunched();
});

test('without docker the project page says why it has no lifecycle buttons', function () {
    $this->fakeDocker(results: ["*'version'*" => Process::result(exitCode: 1), "*'ps' '-a'*" => Process::result(exitCode: 1)]);
    $this->linked('shop');

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->assertSee('Docker no responde')
        ->assertSee('Inicia Docker Desktop, OrbStack o Colima.')
        ->assertDontSeeHtml('wire:click="start"')
        ->assertDontSee('Verificando sitio');
});

test('without the dockyard machine the project page offers to start it', function () {
    $this->simulateMac();
    $this->useDockyardMachine();
    $this->fakeDocker(results: ["*'version'*" => Process::result(exitCode: 1), "*'ps' '-a'*" => Process::result(exitCode: 1), ...$this->operationLaunches()]);
    $this->linked('shop');

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->assertSee('La máquina de Dockyard no responde')
        ->call('startMachine');

    $this->assertOperationLaunched(OperationKey::runtime(), ['dockyard:runtime', 'start']);
});

test('with docker answering the project page shows no docker callout', function () {
    $this->linked('shop');

    Livewire::test(Show::class, ['slug' => 'shop'])
        ->assertDontSee('Docker no responde')
        ->assertSeeHtml('wire:click="start"');
});

test('the header says how many services the user stopped, except while an operation runs', function () {
    $this->fakeDocker(['shop' => ['web' => 'exited', 'db' => 'running']], $this->operationLaunches());
    $this->linked('shop', https: false)->services()->where('name', 'web')->update(['stopped_by_user' => true]);

    $page = Livewire::test(Show::class, ['slug' => 'shop'])
        ->assertSee('1 detenido por ti')
        ->assertDontSee('Parcial');

    $this->startOperation(OperationKey::project('shop'));

    $page->call('refreshState')->assertDontSee('1 detenido por ti');
});
