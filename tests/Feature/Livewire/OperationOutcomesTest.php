<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use App\Events\StateChanged;
use App\Livewire\OperationOutcomes;
use App\View\Toast;
use Livewire\Livewire;

beforeEach(function () {
    $this->fakeDocker();
    $this->linked('shop');
});

test('an operation launched from the window shows its outcome once it ends', function (Closure $finish, array $toast) {
    $this->startOperation(OperationKey::project('shop'));
    $component = Livewire::test(OperationOutcomes::class)
        ->dispatch(OperationOutcomes::OPERATION_STARTED, key: 'project:shop')
        ->assertNotDispatched(Toast::EVENT);

    $finish(app(Operations::class));

    $component->dispatch('native:'.StateChanged::class)
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => array_intersect_key($params, $toast) === $toast)
        ->assertSet('watching', []);
})->with([
    'success' => [
        fn (Operations $operations) => $operations->finish(OperationKey::project('shop'), true),
        ['variant' => 'success', 'heading' => null, 'text' => 'Se inició shop'],
    ],
    'failure' => [
        fn (Operations $operations) => $operations->finish(OperationKey::project('shop'), false, new Message('Port 8080 is already allocated.')),
        ['variant' => 'danger', 'heading' => 'No se pudo iniciar shop', 'text' => 'Port 8080 is already allocated.'],
    ],
    'failure in the language of the interface' => [
        fn (Operations $operations) => $operations->finish(OperationKey::project('shop'), false, new Message('Project [:slug] is not registered.', ['slug' => 'shop'])),
        ['variant' => 'danger', 'heading' => 'No se pudo iniciar shop', 'text' => 'El proyecto [shop] no está registrado.'],
    ],
    'failure with what docker printed: only what to do, the output stays in the log' => [
        fn (Operations $operations) => $operations->finish(OperationKey::project('shop'), false, new Message(':name could not be started', ['name' => 'shop'], 'Error response from daemon: Get "https://registry-1.docker.io/v2/": dial tcp: lookup registry-1.docker.io: no such host')),
        ['variant' => 'danger', 'heading' => 'No se pudo iniciar shop', 'text' => 'No hay conexión a internet o el servidor no respondió. Revisa tu conexión e inténtalo de nuevo.'],
    ],
    'failure with output dockyard does not recognise: the outcome alone' => [
        fn (Operations $operations) => $operations->finish(OperationKey::project('shop'), false, new Message(':name could not be started', ['name' => 'shop'], 'Bind for 0.0.0.0:8080 failed: port is already allocated')),
        ['variant' => 'danger', 'heading' => null, 'text' => 'No se pudo iniciar shop'],
    ],
    'warning with what a command printed' => [
        fn (Operations $operations) => $operations->finish(OperationKey::project('shop'), true, warnings: [new Message('Caddy did not reload', detail: 'adapting config: invalid')]),
        ['variant' => 'warning', 'heading' => 'Se inició shop, con un aviso', 'text' => 'Caddy did not reload.'],
    ],
    'warning' => [
        fn (Operations $operations) => $operations->finish(OperationKey::project('shop'), true, warnings: [new Message('Browsers will warn.')]),
        ['variant' => 'warning', 'heading' => 'Se inició shop, con un aviso', 'text' => 'Browsers will warn.'],
    ],
]);

test('an operation that ended before the window heard of it is shown at once', function () {
    $this->finishedOperation(OperationKey::router(), true, label: OperationLabel::StartingRouter);

    Livewire::test(OperationOutcomes::class)
        ->dispatch(OperationOutcomes::OPERATION_STARTED, key: 'router')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['text'] === 'Se inició el router');
});

test('the outcome of an operation on one service names the service and its project', function () {
    $this->finishedOperation(OperationKey::project('shop'), true, label: OperationLabel::StoppingService, target: 'queue');

    Livewire::test(OperationOutcomes::class)
        ->dispatch(OperationOutcomes::OPERATION_STARTED, key: 'project:shop')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['text'] === 'Se detuvo queue de shop');
});

test('a cancelled operation shows nothing: its cancel already said so', function () {
    $this->cancellableOperation(OperationKey::project('shop'));
    $component = Livewire::test(OperationOutcomes::class)->dispatch(OperationOutcomes::OPERATION_STARTED, key: 'project:shop');

    app(Operations::class)->cancel(OperationKey::project('shop'));

    $component->dispatch('native:'.StateChanged::class)
        ->assertNotDispatched(Toast::EVENT)
        ->assertSet('watching', []);
});

test('an operation still running keeps being followed', function () {
    $this->startOperation(OperationKey::project('shop'));

    Livewire::test(OperationOutcomes::class)
        ->dispatch(OperationOutcomes::OPERATION_STARTED, key: 'project:shop')
        ->dispatch('native:'.StateChanged::class)
        ->assertNotDispatched(Toast::EVENT)
        ->assertSet('watching', ['project:shop']);
});

test('a key that is not an operation is ignored', function () {
    Livewire::test(OperationOutcomes::class)
        ->dispatch(OperationOutcomes::OPERATION_STARTED, key: '../etc')
        ->assertSet('watching', []);
});
