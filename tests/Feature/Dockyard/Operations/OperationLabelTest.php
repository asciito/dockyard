<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\OperationState;

test('the label is shown in the language of the interface', function () {
    $state = OperationState::started(OperationLabel::StartingRouter);

    expect($state->labelText())->toBe('Iniciando el router');

    app()->setLocale('en');
    expect($state->labelText())->toBe('Starting the router');
});

test('an outcome names what the operation acted on', function () {

    expect(OperationLabel::Starting->outcome(true, OperationKey::project('shop'), 'Shop'))->toBe('Se inició Shop')
        ->and(OperationLabel::Starting->outcome(false, OperationKey::project('shop')))->toBe('No se pudo iniciar shop')
        ->and(OperationLabel::Removing->outcome(false, OperationKey::project('shop'), 'shop'))->toBe('No se pudo quitar shop')
        ->and(OperationLabel::Removing->outcome(false, OperationKey::addon('mysql'), 'mysql'))->toBe('No se pudo eliminar mysql')
        ->and(OperationLabel::StoppingEverything->outcome(true, OperationKey::teardown()))->toBe('Se detuvo todo');
});

test('the outcome of an operation on a service names its project', function () {
    expect(OperationLabel::StoppingService->outcome(true, OperationKey::project('shop'), 'Shop'))->toBe('Se detuvo un servicio de Shop')
        ->and(OperationLabel::StartingService->outcome(false, OperationKey::project('shop'), 'Shop'))->toBe('No se pudo iniciar un servicio de Shop')
        ->and(OperationLabel::RestartingService->outcome(true, OperationKey::project('shop'), 'Shop'))->toBe('Se reinició un servicio de Shop');
});

test('an operation on one service or one database names it, while it runs and in its outcome', function (OperationLabel $label, OperationKey $key, string $running, string $done, string $failed) {
    expect(OperationState::started($label, target: 'blog')->labelText())->toBe($running)
        ->and($label->outcome(true, $key, 'Shop', 'blog'))->toBe($done)
        ->and($label->outcome(false, $key, 'Shop', 'blog'))->toBe($failed);
})->with([
    'starting a service' => [OperationLabel::StartingService, OperationKey::project('shop'), 'Iniciando blog', 'Se inició blog de Shop', 'No se pudo iniciar blog de Shop'],
    'stopping a service' => [OperationLabel::StoppingService, OperationKey::project('shop'), 'Deteniendo blog', 'Se detuvo blog de Shop', 'No se pudo detener blog de Shop'],
    'restarting a service' => [OperationLabel::RestartingService, OperationKey::project('shop'), 'Reiniciando blog', 'Se reinició blog de Shop', 'No se pudo reiniciar blog de Shop'],
    'creating a database' => [OperationLabel::CreatingDatabase, OperationKey::addon('shop'), 'Creando la base de datos blog', 'Se creó la base de datos blog en Shop', 'No se pudo crear la base de datos blog en Shop'],
    'deleting a database' => [OperationLabel::RemovingDatabase, OperationKey::addon('shop'), 'Eliminando la base de datos blog', 'Se eliminó la base de datos blog de Shop', 'No se pudo eliminar la base de datos blog de Shop'],
]);
