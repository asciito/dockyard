<?php

use App\Dockyard\Host\ProcessSignals;
use Illuminate\Support\Sleep;
use Mockery\MockInterface;

beforeEach(function () {
    $this->signals = $this->partialMock(ProcessSignals::class);
});

test('a process counts as running while it exists', function () {
    $aboveAnyPid = 99_999_999;

    expect($this->signals->isRunning(getmypid()))->toBeTrue()
        ->and($this->signals->isRunning(1))->toBeTrue()
        ->and($this->signals->isRunning($aboveAnyPid))->toBeFalse();
});

test('dockyard never ends the kernel, launchd or a process group by number', function (int $pid) {
    $this->signals->shouldNotReceive('isRunning', 'sendSignal');

    expect(fn () => $this->signals->terminate($pid))->toThrow(InvalidArgumentException::class, "[{$pid}] is not a process Dockyard can end.");
})->with(['the kernel' => 0, 'launchd' => 1, 'a process group' => -5]);

test('no signal reaches its own process group, launchd or every process', function (int $target) {
    // Signal 0 only checks: were the guard missing, nothing would be ended.
    expect(fn () => $this->signals->sendSignal($target, 0))->toThrow(InvalidArgumentException::class, "[{$target}] is not a process Dockyard can signal.");
})->with(['its own process group' => 0, 'launchd' => 1, 'every process' => -1]);

/**
 * Answer every signal $signals sends as if $alive said who is still there.
 * Returns what reads the signals sent so far, as [target, signal].
 *
 * @param  Closure(int $target): bool  $alive  whether the process, or the group for a negative target, still exists
 * @return Closure(): list<array{int, int}>
 */
function recordSignals(ProcessSignals&MockInterface $signals, Closure $alive): Closure
{
    $noSuchProcess = 3;
    $sent = [];

    $signals->shouldReceive('sendSignal')->andReturnUsing(function (int $target, int $signal) use ($alive, &$sent, $noSuchProcess) {
        $sent[] = [$target, $signal];

        return $alive($target) ? 0 : $noSuchProcess;
    });

    return function () use (&$sent): array {
        return $sent;
    };
}

test('a process group that ignores the request to end is killed once the grace period runs out', function () {
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);
    $aboveAnyPid = 99_999_999;
    $sent = recordSignals($this->signals, fn (int $target) => true);

    $this->signals->terminate($aboveAnyPid, graceSeconds: 1);

    Sleep::assertSleptTimes(10);
    expect($sent())->toBe([[-$aboveAnyPid, 15], ...array_fill(0, 11, [-$aboveAnyPid, 0]), [-$aboveAnyPid, 9]]);
});

test('the group is killed when its leader ends but another member ignores the request', function () {
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);
    $aboveAnyPid = 99_999_999;
    $sent = recordSignals($this->signals, fn (int $target) => $target === -$aboveAnyPid);

    $this->signals->terminate($aboveAnyPid, graceSeconds: 1);

    expect($sent())->toContain([-$aboveAnyPid, 9]);
});

test('a process group that ends when asked is not waited on', function () {
    Sleep::fake();
    $aboveAnyPid = 99_999_999;
    $signals = 0;
    $sent = recordSignals($this->signals, function () use (&$signals) {
        return ++$signals === 1;
    });

    $this->signals->terminate($aboveAnyPid);

    Sleep::assertNeverSlept();
    expect($sent())->toBe([[-$aboveAnyPid, 15], [-$aboveAnyPid, 0]]);
});

test('a process that leads no group is ended alone', function () {
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);
    $aboveAnyPid = 99_999_999;
    $sent = recordSignals($this->signals, fn (int $target) => $target === $aboveAnyPid);

    $this->signals->terminate($aboveAnyPid, graceSeconds: 1);

    expect($sent())->toContain([$aboveAnyPid, 15], [$aboveAnyPid, 9])
        ->not->toContain([-$aboveAnyPid, 9]);
});
