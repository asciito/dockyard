<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Warnings;
use App\View\Toast;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\AttemptingComponent;

beforeEach(function () {
    config(['app.debug' => false]);
});

function attempting(Closure $action): Testable
{
    AttemptingComponent::$action = $action;

    return Livewire::test(AttemptingComponent::class)->call('run');
}

test('an unexpected error is told in a sentence of dockyard, never with its own message', function () {
    attempting(fn () => throw new RuntimeException('SQLSTATE[HY000]: secret'))
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'danger'
            && $params['text'] === __('Dockyard ran into a problem and could not finish. Try again; if it keeps happening, the details are in its log (Settings › Maintenance).'));
});

test('a failure of dockyard is told without what the command printed', function () {
    attempting(fn () => throw DockyardException::commandFailed(':name could not be started', 'dial tcp: lookup registry-1.docker.io: no such host', ['name' => 'shop']))
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['text'] === 'No se pudo iniciar shop. No hay conexión a internet o el servidor no respondió. Revisa tu conexión e inténtalo de nuevo.');
});

test('a warning is told without what the command printed', function () {
    attempting(fn () => app(Warnings::class)->add(new Message('Caddy did not reload', detail: 'adapting config: invalid')))
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'warning' && $params['text'] === 'Caddy did not reload.');
});

test('while developing, an unexpected error reaches the developer as it is', function () {
    config(['app.debug' => true]);

    attempting(fn () => throw new RuntimeException('a bug'));
})->throws(RuntimeException::class, 'a bug');
