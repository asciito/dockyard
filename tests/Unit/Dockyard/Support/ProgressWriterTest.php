<?php

use App\Dockyard\Support\ProgressWriter;

test('lines end with a line break and raw text is written as it is', function () {
    $written = [];
    $progress = ProgressWriter::to(function (string $text) use (&$written) {
        $written[] = $text;
    });

    $progress->line('Starting the router…');
    $progress->write('raw output');

    expect($written)->toBe(["Starting the router…\n", 'raw output']);
});

test('a progress callback is adapted to the one a process expects', function () {
    $written = [];
    $callback = ProgressWriter::forProcess(function (string $text) use (&$written) {
        $written[] = $text;
    });

    $callback('out', 'first');
    $callback('err', 'second');

    expect($written)->toBe(['first', 'second']);
});

test('no progress callback stays without one for a process', function () {
    expect(ProgressWriter::forProcess(null))->toBeNull();
});
