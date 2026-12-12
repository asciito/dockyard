<?php

use App\Livewire\ActionFailures;
use App\View\Toast;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Tests\Support\FailingComponent;

beforeEach(function () {
    config(['app.debug' => false]);
    Exceptions::fake();
});

test('an action that fails unexpectedly shows a toast and the component goes on', function () {
    Livewire::test(FailingComponent::class)
        ->call('failUnexpectedly')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['variant'] === 'danger' && $params['text'] === __('Dockyard ran into a problem and could not finish. Try again; if it keeps happening, the details are in its log (Settings › Maintenance).'))
        ->assertSee('Rendered 2');

    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'SQLSTATE[HY000]: secret');
});

test('a failure of dockyard in an action is told in the language of the interface', function () {
    Livewire::test(FailingComponent::class)
        ->call('failAsDockyard')
        ->assertDispatched(Toast::EVENT, fn (string $event, array $params) => $params['text'] === 'No se pudo iniciar shop.');

    Exceptions::assertNothingReported();
});

test('validation errors stay on their fields', function () {
    Livewire::test(FailingComponent::class)
        ->call('failValidation')
        ->assertHasErrors('renders')
        ->assertNotDispatched(Toast::EVENT);
});

test('an http error is left to its own page', function () {
    Livewire::test(FailingComponent::class)->call('failMissing')->assertStatus(404);
});

test('a poll, a lazy load or a refresh is left to the request, so the window says it once', function (string $method, array $metadata, bool $handled) {
    expect(ActionFailures::handles($method, $metadata))->toBe($handled);
})->with([
    'an action' => ['save', [], true],
    'an event listener' => ['__dispatch', [], true],
    'a poll' => ['refreshState', ['type' => 'poll'], false],
    'a lazy load' => ['__lazyLoad', [], false],
]);

test('a view that fails is not stopped: it has nothing to show', function () {
    Livewire::test(FailingComponent::class)->set('failRender', true);
})->throws(RuntimeException::class, 'the view failed');

test('while developing, a failing action reaches the developer as it is', function () {
    config(['app.debug' => true]);

    Livewire::test(FailingComponent::class)->call('failUnexpectedly');
})->throws(RuntimeException::class, 'secret');
