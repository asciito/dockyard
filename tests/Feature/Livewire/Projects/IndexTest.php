<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Livewire\Projects\Index;
use App\View\Toast;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('the description sets the domain as selectable inline code', function () {
    Livewire::test(Index::class)->assertSeeHtml('<code class="font-mono text-code-inline text-ink">*.localhost</code>');
});

test('the list says why the last operation of a project failed', function () {
    $this->linked('shop');
    $this->finishedOperation(OperationKey::project('shop'), false, new Message('Port 8080 is already allocated'));

    $this->get('/')->assertOk()->assertSee('Falló: Port 8080 is already allocated');
});

test('the list shows the warning the last operation of a project ended with', function () {
    $this->linked('shop');
    $this->finishedOperation(OperationKey::project('shop'), true, new Message('shop is running'), [new Message('Browsers will warn until macOS trusts the local CA.')]);

    $this->get('/')->assertOk()->assertSee('Aviso: Browsers will warn until macOS trusts the local CA.');
});

test('the list shows an operation in progress instead of the lifecycle actions', function () {
    $this->linked('shop');
    $this->startOperation(OperationKey::project('shop'));

    $this->get('/')->assertOk()->assertSee('Iniciando…')->assertDontSee('Iniciar shop');
});

test('a project site opens from its slug', function () {
    $this->fakeDocker(results: ["'open' *" => Process::result()]);
    $this->linked('shop');

    Livewire::test(Index::class)->call('openSite', 'shop');

    Process::assertRan(fn (PendingProcess $p) => $p->command === ['open', 'http://shop.localhost']);
});

test('a project being added shows as a provisional card until it is registered', function () {
    $this->startOperation(OperationKey::project('blog'), OperationLabel::Adding);

    $this->get('/')->assertOk()
        ->assertSee('blog.localhost')
        ->assertSee('Agregando…')
        ->assertDontSee('Ver registro');
});

test('a project that could not be added keeps its card with the reason until it is discarded', function () {
    $this->finishedOperation(OperationKey::project('blog'), false, new Message('The compose file has no service.'), label: OperationLabel::Adding);

    Livewire::test(Index::class)
        ->assertSee('No se pudo agregar blog: The compose file has no service.')
        ->call('showOperationLog', 'project:blog')
        ->assertSet('viewingOperationLog', true)
        ->assertSee('Registro de blog')
        ->call('discard', 'blog')
        ->assertSet('viewingOperationLog', false)
        ->assertDontSee('No se pudo agregar blog');

    expect(app(Operations::class)->states())->not->toHaveKey('project:blog');
});

test('a project that is registered shows no provisional card', function () {
    $this->linked('shop');
    $this->startOperation(OperationKey::project('shop'), OperationLabel::Adding);

    Livewire::test(Index::class)
        ->assertViewHas('pending', fn (Collection $pending) => $pending->isEmpty())
        ->assertDontSeeHtml('wire:key="pending-shop"');
});

test('each project card counts its running containers', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running', 'db' => 'running', 'queue' => 'exited']]);
    $this->linked('shop');

    $this->get('/')->assertOk()
        ->assertSeeInOrder(['Dirección', 'Contenedores', '2/3'])
        ->assertSee('2 de 3 en ejecución')
        ->assertDontSee('<table', false);
});

test('in the app the list polls slowly, unless the log of a project being added is open', function () {
    $this->insideNativeApp();
    $this->startOperation(OperationKey::project('blog-api'), OperationLabel::Adding);

    $component = Livewire::test(Index::class);
    $component->assertViewHas('poll', '30s');

    $component->call('showOperationLog', 'project:blog-api')->assertViewHas('poll', '2s');
});

test('an unknown filter shows every project', function () {
    $this->linked('shop');

    Livewire::withQueryParams(['filter' => 'nope'])->test(Index::class)
        ->assertSet('filter', 'all')
        ->assertSee('shop')
        ->set('filter', '../running')
        ->assertSet('filter', 'all');
});

test('selected projects start, restart or stop together, each as its own operation', function (string $action, string $slug, string $command) {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running'], 'api' => ['web' => 'running']], results: $this->operationLaunches());
    $this->linked('shop');
    $this->linked('blog');
    $this->linked('api');

    Livewire::test(Index::class)
        ->set('selected', ['shop', 'blog'])
        ->call($action)
        ->assertSet('selected', []);

    $this->assertOperationLaunched(OperationKey::project($slug), [$command, '--', $slug]);
    $this->assertOperationNotLaunched(OperationKey::project('api'));
})->with([
    'start the stopped ones' => ['startSelected', 'blog', 'dockyard:up'],
    'restart the running ones' => ['restartSelected', 'shop', 'dockyard:restart'],
    'stop the running ones' => ['stopSelected', 'shop', 'dockyard:down'],
]);

test('a selected project with an operation running is skipped', function () {
    $this->linked('shop');
    $this->linked('blog');
    $this->startOperation(OperationKey::project('shop'));

    Livewire::test(Index::class)->set('selected', ['shop', 'blog'])->call('startSelected');

    $this->assertOperationLaunched(OperationKey::project('blog'), ['dockyard:up', '--', 'blog']);
    $this->assertOperationNotLaunched(OperationKey::project('shop'));
});

test('a selected project held by a command in the terminal says why it did not start', function () {
    Sleep::fake(syncWithCarbon: true);
    $this->linked('shop');
    $this->linked('blog');
    $lock = FileLock::acquire(app(Paths::class)->operationLock(OperationKey::project('shop')->fileName()));

    Livewire::test(Index::class)
        ->set('selected', ['shop', 'blog'])
        ->call('startSelected')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'danger'
            && $params['text'] === 'Otro proceso ya está trabajando en esto. Vuelve a intentarlo cuando termine.');

    $this->assertOperationLaunched(OperationKey::project('blog'), ['dockyard:up', '--', 'blog']);

    $lock->release();
});

test('only the projects on screen stay selected', function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']]);
    $this->linked('shop');
    $this->linked('blog');

    Livewire::test(Index::class)
        ->set('selected', ['shop', 'blog', 'gone'])
        ->assertSet('selected', ['shop', 'blog'])
        ->assertSee('2 seleccionados')
        ->set('filter', 'running')
        ->assertSet('selected', ['shop']);
});

test('without docker nothing can be selected', function () {
    $this->linked('shop');
    $this->fakeDocker(results: ["*'version' '--format'*" => Process::result(exitCode: 1)]);

    Livewire::test(Index::class)
        ->assertDontSeeHtml('select-all-')
        ->set('selected', ['shop'])
        ->assertSet('selected', [])
        ->call('startSelected');

    $this->assertOperationNotLaunched();
});

test('the lifecycle buttons of a project card launch their command as an operation', function (string $action, string $command) {
    $this->linked('shop');

    Livewire::test(Index::class)->call($action, 'shop');

    $this->assertOperationLaunched(OperationKey::project('shop'), [$command, '--', 'shop']);
})->with([
    'start' => ['start', 'dockyard:up'],
    'stop' => ['stop', 'dockyard:down'],
    'restart' => ['restart', 'dockyard:restart'],
]);

test('the lifecycle buttons of a project that is not registered launch nothing', function (string $action) {
    Livewire::test(Index::class)->call($action, 'ghost');

    $this->assertOperationNotLaunched();
})->with(['start', 'stop', 'restart']);

test('the card of a project says how many services the user stopped and stays running', function (array $stopped, string $note) {
    $this->fakeDocker(['shop' => ['web' => 'running', ...array_fill_keys($stopped, 'exited')]]);
    $this->linked('shop', compose: "services:\n  web:\n    image: nginx\n    expose: ['80']\n  db:\n    image: postgres\n  queue:\n    image: php\n")
        ->services()->whereIn('name', $stopped)->update(['stopped_by_user' => true]);

    Livewire::test(Index::class)
        ->assertSee($note)
        ->assertSee('En ejecución')
        ->assertDontSee('Parcial');
})->with([
    'one' => [['db'], '1 detenido por ti'],
    'several' => [['db', 'queue'], '2 detenidos por ti'],
]);

test('the card of a project with a service that keeps restarting says so and offers to stop it', function () {
    $this->fakeDocker(['shop' => ['web' => 'restarting', 'db' => 'exited']]);
    $this->linked('shop')->services()->where('name', 'db')->update(['stopped_by_user' => true]);

    Livewire::test(Index::class)
        ->assertSee('Parcial')
        ->assertSee('1 se reinicia en bucle · 1 detenido por ti')
        ->assertSee('Detener shop')
        ->assertDontSee('Iniciar shop');
});
