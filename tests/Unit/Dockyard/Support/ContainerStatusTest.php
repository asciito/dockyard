<?php

use App\Dockyard\Support\ContainerStatus;
use App\Dockyard\Support\RunState;

test('the state follows how many containers are running', function (array $states, RunState $state, int $running) {
    $containers = array_map(fn (string $state) => [
        'id' => 'c1',
        'name' => 'shop-web-1',
        'service' => 'web',
        'state' => $state,
        'status' => '',
        'image' => 'nginx',
        'ports' => '',
    ], $states);

    $status = ContainerStatus::summarize($containers);

    expect($status->state)->toBe($state)
        ->and($status->running)->toBe($running)
        ->and($status->total)->toBe(count($states))
        ->and($status->containers)->toBe($containers);
})->with([
    'no containers' => [[], RunState::Stopped, 0],
    'none running' => [['exited', 'created'], RunState::Stopped, 0],
    'being removed' => [['removing'], RunState::Stopped, 0],
    'some running' => [['running', 'exited'], RunState::Partial, 1],
    'one keeps restarting next to one that runs' => [['running', 'restarting'], RunState::Partial, 1],
    'one keeps restarting and none runs' => [['restarting', 'exited'], RunState::Partial, 0],
    'paused' => [['paused'], RunState::Partial, 0],
    'all running' => [['running', 'running'], RunState::Running, 2],
]);

test('a service the user stopped is left out while none of its containers runs', function (string $state, RunState $expected, array $stoppedByUser) {
    $container = fn (string $service, string $state) => [
        'id' => $service, 'name' => "shop-{$service}-1", 'service' => $service, 'state' => $state, 'status' => '', 'image' => 'nginx', 'ports' => '',
    ];

    $status = ContainerStatus::summarize([$container('web', 'running'), $container('db', $state)], ['db']);

    expect($status->state)->toBe($expected)
        ->and($status->stoppedByUser)->toBe($stoppedByUser)
        ->and([$status->running, $status->total])->toBe([$state === 'running' ? 2 : 1, 2]);
})->with([
    'stopped' => ['exited', RunState::Running, ['db']],
    'running again' => ['running', RunState::Running, []],
    'restarting on its own' => ['restarting', RunState::Partial, []],
]);
