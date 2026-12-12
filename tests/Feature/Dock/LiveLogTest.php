<?php

/*
 * The live log of the UI library: the output of an operation while it runs.
 */

use Dom\Element;
use Illuminate\View\ViewException;

beforeEach(function () {
    app()->setLocale('en');
});

function renderLiveLog(string $log, string $status = 'running'): Element
{
    return renderDock('<dock:live-log :log="$log" :status="$status" />', ['log' => $log, 'status' => $status])->querySelector('[data-dock-live-log]');
}

test('while it runs it shows the log, says it is in progress and can be paused', function () {
    $liveLog = renderLiveLog("==> Installing colima\n");

    expect($liveLog->getAttribute('x-data'))->toBe('dockLiveLog')
        ->and($liveLog->querySelector('pre')->textContent)->toContain('==> Installing colima')
        ->and($liveLog->textContent)->toContain('In progress')
        ->and($liveLog->querySelector('button[x-on\:click="toggle()"]')?->textContent)->toContain('Pause')
        ->and(trim($liveLog->querySelector('[role="status"]')->textContent))->toBe('');
});

test('a live log can be paused, says when it is, and never announces an end', function () {
    $liveLog = renderLiveLog("shop-web-1  | GET / 200\n", 'live');

    expect($liveLog->textContent)->toContain('Live')
        ->and($liveLog->querySelector('[x-show="!following"]')->textContent)->toContain('Paused')
        ->and($liveLog->querySelector('button[x-on\:click="toggle()"]')?->textContent)->toContain('Pause')
        ->and(trim($liveLog->querySelector('[role="status"]')->textContent))->toBe('');
});

test('before any output it says it waits for it', function () {
    $liveLog = renderLiveLog('');

    expect($liveLog->querySelector('pre'))->toBeNull()
        ->and($liveLog->textContent)->toContain('Waiting for the output…');
});

test('once it ends it says how, announces it once and cannot be paused', function (string $status, string $word, string $announcement) {
    $liveLog = renderLiveLog("done\n", $status);

    expect($liveLog->textContent)->toContain($word)
        ->and($liveLog->querySelector('button[x-on\:click="toggle()"]'))->toBeNull()
        ->and(trim($liveLog->querySelector('[role="status"]')->textContent))->toBe($announcement);
})->with([
    'succeeded' => ['succeeded', 'Finished', 'The operation finished.'],
    'failed' => ['failed', 'Failed', 'The operation failed.'],
    'cancelled' => ['cancelled', 'Cancelled', 'The operation was cancelled.'],
]);

test('an unknown status is refused', function () {
    renderLiveLog('x', 'paused');
})->throws(ViewException::class, 'Unknown live log status [paused]. Use running, live, succeeded, failed or cancelled.');
