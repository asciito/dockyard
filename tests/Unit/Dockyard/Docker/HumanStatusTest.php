<?php

use App\Dockyard\Docker\HumanStatus;

test('container uptimes under a minute do not tick by the second', function (string $status, string $shown) {
    expect(HumanStatus::of($status))->toBe($shown);
})->with([
    'seconds up' => ['Up 12 seconds', 'Up less than a minute'],
    'less than a second up, with health' => ['Up Less than a second (health: starting)', 'Up less than a minute (health: starting)'],
    'exited seconds ago' => ['Exited (0) 3 seconds ago', 'Exited (0) less than a minute ago'],
    'minutes up' => ['Up 28 minutes (healthy)', 'Up 28 minutes (healthy)'],
    'about a minute up' => ['Up About a minute', 'Up About a minute'],
]);
