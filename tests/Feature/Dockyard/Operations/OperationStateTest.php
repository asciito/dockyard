<?php

use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Support\Message;

test('a stored state reads back the same', function () {
    $this->travelTo('2026-12-06 10:00:01');
    $state = OperationState::started(OperationLabel::Starting, 4242);

    $this->travelTo('2026-12-06 10:00:09');
    $stored = $state->finished(true, new Message('shop is running'), [new Message('Browsers will warn.')])->toArray();

    expect($stored)->toBe([
        'running' => false,
        'label' => 'Starting',
        'started_at' => '2026-12-06T10:00:01+00:00',
        'pid' => 4242,
        'successful' => true,
        'message' => ['template' => 'shop is running'],
        'warnings' => [['template' => 'Browsers will warn.']],
        'finished_at' => '2026-12-06T10:00:09+00:00',
    ])->and(OperationState::fromArray($stored)->toArray())->toBe($stored);
});

test('a state with nothing stored is no operation', function () {
    $state = OperationState::fromArray([]);

    expect($state->running)->toBeFalse()
        ->and($state->failed())->toBeFalse()
        ->and($state->labelText())->toBe('Trabajando')
        ->and($state->toArray())->toBe(['running' => false]);
});

test('fields that make no sense are left out', function () {
    $state = OperationState::fromArray([
        'running' => 'yes',
        'label' => 'Deploying',
        'started_at' => 'yesterday-ish',
        'pid' => '4242',
        'successful' => 1,
        'message' => ['boom'],
        'target' => ['queue'],
    ]);

    expect($state->toArray())->toBe(['running' => false]);
});

test('an operation fails only once it ends with an error', function () {
    $running = OperationState::started(OperationLabel::Starting);

    expect($running->failed())->toBeFalse()
        ->and($running->finished(false, new Message('Port 8080 is already allocated'))->failed())->toBeTrue()
        ->and($running->finished(true)->failed())->toBeFalse();
});

test('an operation warns only when it worked and left a warning', function () {
    $running = OperationState::started(OperationLabel::Starting);

    expect($running->finished(true, warnings: [new Message('Browsers will warn.')])->warned())->toBeTrue()
        ->and($running->finished(true)->warned())->toBeFalse()
        ->and($running->finished(false, warnings: [new Message('Browsers will warn.')])->warned())->toBeFalse();
});

test('only a failed operation has a failure, even without a message', function () {
    $running = OperationState::started(OperationLabel::Starting);

    expect($running->finished(false, new Message('Port 8080 is already allocated'))->failure())->toBe('Port 8080 is already allocated')
        ->and($running->finished(false)->failure())->toBe('')
        ->and($running->finished(true, warnings: [new Message('Browsers will warn.')])->failure())->toBeNull()
        ->and($running->failure())->toBeNull();
});

test('a cancelled operation neither worked nor failed', function () {
    $this->travelTo('2026-12-06 10:00:09');
    $state = OperationState::started(OperationLabel::Starting, 4242)->cancel();

    expect($state)
        ->running->toBeFalse()
        ->cancelled->toBeTrue()
        ->successful->toBeNull()
        ->and($state->failed())->toBeFalse()
        ->and($state->warned())->toBeFalse()
        ->and(OperationState::fromArray($state->toArray()))->toEqual($state);
});

test('an operation launched from the app says so until it ends', function () {
    $this->freezeSecond();
    $state = OperationState::started(OperationLabel::Starting, notify: true)->withPid(4242);

    expect($state->toArray())->toHaveKey('notify', true)
        ->and($state->finished(false, new Message('Port 8080 is already allocated'))->notify)->toBeTrue()
        ->and($state->cancel()->notify)->toBeTrue()
        ->and(OperationState::fromArray($state->toArray()))->toEqual($state)
        ->and(OperationState::started(OperationLabel::Starting)->toArray())->not->toHaveKey('notify');
});

test('an operation keeps what it works on until it ends', function () {
    $this->freezeSecond();
    $state = OperationState::started(OperationLabel::StoppingService, target: 'queue')->withPid(4242)->withStep(null);

    expect($state->toArray())->toHaveKey('target', 'queue')
        ->and($state->finished(true)->target)->toBe('queue')
        ->and($state->cancel()->target)->toBe('queue')
        ->and(OperationState::fromArray($state->toArray()))->toEqual($state);
});

test('a state written before operations kept what they work on is still read', function () {
    $state = OperationState::fromArray(['running' => true, 'label' => 'Stopping a service', 'started_at' => '2026-12-06T10:00:01+00:00']);

    expect($state)
        ->running->toBeTrue()
        ->target->toBeNull()
        ->and($state->labelText())->toBe('Deteniendo un servicio');
});

test('a date that is not a timestamp is left out', function (string $date) {
    expect(OperationState::fromArray(['started_at' => $date, 'finished_at' => $date]))
        ->startedAt->toBeNull()
        ->finishedAt->toBeNull();
})->with(['empty' => '', 'a word' => 'tomorrow', 'a date only' => '2026-12-06']);
