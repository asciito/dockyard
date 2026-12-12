<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLog;
use App\Dockyard\Support\Paths;

test('the log shows only its last lines', function () {
    app(Paths::class)->ensure();
    file_put_contents(app(Paths::class)->log('project.shop'), "one\ntwo\nthree\n");

    expect(app(OperationLog::class)->lastLines(OperationKey::project('shop'), lines: 2))->toBe("two\nthree");
});

test('a long log is read from its end', function () {
    app(Paths::class)->ensure();
    $lines = array_map(fn (int $number) => "line {$number} ".str_repeat('x', 100), range(1, 3000));
    file_put_contents(app(Paths::class)->log('project.shop'), implode("\n", $lines)."\n\n");

    expect(app(OperationLog::class)->lastLines(OperationKey::project('shop'), lines: 1000))
        ->toBe(implode("\n", array_slice($lines, -1000)));
});

test('a log with one very long line is read only up to a cap from its end', function () {
    app(Paths::class)->ensure();
    $size = 3 * 1048576;
    file_put_contents(app(Paths::class)->log('project.shop'), str_repeat('a', $size - 1).'z');

    $log = app(OperationLog::class)->lastLines(OperationKey::project('shop'));

    expect(strlen($log))->toBeGreaterThan(0)->toBeLessThan($size)->toBeLessThanOrEqual(1048576)
        ->and($log)->toEndWith('az');
});

test('a log cut by the cap starts on a whole character', function () {
    app(Paths::class)->ensure();
    file_put_contents(app(Paths::class)->log('project.shop'), str_repeat('é', 1572864).'a');

    $log = app(OperationLog::class)->lastLines(OperationKey::project('shop'));

    expect(mb_check_encoding($log, 'UTF-8'))->toBeTrue()
        ->and($log)->toEndWith('éa');
});

test('an operation without a log has an empty log', function () {
    expect(app(OperationLog::class)->lastLines(OperationKey::project('shop')))->toBe('');
});
