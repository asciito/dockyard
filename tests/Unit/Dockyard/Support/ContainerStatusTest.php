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
    'some running' => [['running', 'exited'], RunState::Partial, 1],
    'all running' => [['running', 'running'], RunState::Running, 2],
]);
