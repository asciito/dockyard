<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use App\Events\StateChanged;
use App\Livewire\OperationOutcomes;
use App\Livewire\RouterStatus;
use App\View\Toast;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches());
});

test('router status re renders when the supervisor reports a change', function () {
    $component = Livewire::test(RouterStatus::class)->assertSee('Detenido');
    $this->startOperation(OperationKey::router(), OperationLabel::StartingRouter);

    $component->dispatch('native:'.StateChanged::class);

    $component->assertSee('Iniciando el router…');
});

test('starting the router says so and asks the window to follow the operation', function () {
    Livewire::test(RouterStatus::class)
        ->call('toggle')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'info' && $params['text'] === 'Iniciando el router…')
        ->assertDispatched(OperationOutcomes::OPERATION_STARTED, key: 'router');
});

test('nothing is said when the operation is already running', function () {
    $this->startOperation(OperationKey::router(), OperationLabel::StartingRouter);

    Livewire::test(RouterStatus::class)
        ->call('toggle')
        ->assertNotDispatched(Toast::EVENT)
        ->assertNotDispatched(OperationOutcomes::OPERATION_STARTED);
});

test('a command in the terminal holding the router shows why nothing started', function () {
    Sleep::fake(syncWithCarbon: true);
    $lock = FileLock::acquire(app(Paths::class)->operationLock('router'));

    Livewire::test(RouterStatus::class)
        ->call('toggle')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'danger'
            && $params['heading'] === 'No se pudo iniciar el router'
            && $params['text'] === 'Otro proceso ya está trabajando en esto. Vuelve a intentarlo cuando termine.')
        ->assertNotDispatched(OperationOutcomes::OPERATION_STARTED);

    $lock->release();
});
