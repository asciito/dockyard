<?php

use App\Dockyard\Docker\ComposeLogs;

test('the lines of every container come in time order, whatever order compose wrote them in', function () {
    $log = implode("\n", [
        'app-1        | 2026-12-12T03:40:43.300000000Z app started',
        'app-1        | 2026-12-12T03:41:05.000000000Z GET / 200',
        'scheduler-1  | 2026-12-12T03:40:43.100000000Z scheduler started',
        'scheduler-1  | 2026-12-12T03:41:00.000000000Z No scheduled commands are ready to run.',
    ]);

    expect(ComposeLogs::inTimeOrder($log))->toBe(implode("\n", [
        'scheduler-1  | 2026-12-12T03:40:43.100000000Z scheduler started',
        'app-1        | 2026-12-12T03:40:43.300000000Z app started',
        'scheduler-1  | 2026-12-12T03:41:00.000000000Z No scheduled commands are ready to run.',
        'app-1        | 2026-12-12T03:41:05.000000000Z GET / 200',
    ]));
});

test('the lines without a time, the errors of compose, stay at the end', function () {
    $log = implode("\n", [
        'web-1  | 2026-12-12T03:40:45.000000000Z second',
        'app-1  | 2026-12-12T03:40:44.000000000Z first',
        'service "db" is not running',
    ]);

    expect(ComposeLogs::inTimeOrder($log))->toBe(implode("\n", [
        'app-1  | 2026-12-12T03:40:44.000000000Z first',
        'web-1  | 2026-12-12T03:40:45.000000000Z second',
        'service "db" is not running',
    ]));
});

test('the bars line up after the longest container name, however compose padded each line', function () {
    $log = implode("\n", [
        'vite-1  | 2026-12-12T03:58:41.000000000Z vite',
        'vite-1       | 2026-12-12T03:58:42.000000000Z vite again',
        'scheduler-1  | 2026-12-12T03:59:00.000000000Z scheduler',
        'app-1 | 2026-12-12T03:59:02.000000000Z app',
    ]);

    expect(ComposeLogs::inTimeOrder($log))->toBe(implode("\n", [
        'vite-1       | 2026-12-12T03:58:41.000000000Z vite',
        'vite-1       | 2026-12-12T03:58:42.000000000Z vite again',
        'scheduler-1  | 2026-12-12T03:59:00.000000000Z scheduler',
        'app-1        | 2026-12-12T03:59:02.000000000Z app',
    ]));
});
