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
