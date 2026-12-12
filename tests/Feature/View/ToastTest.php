<?php

use App\View\Toast;

test('a toast goes away after five seconds unless it reports a failure', function (string $variant, int $duration) {
    expect((new Toast('Se inició shop', $variant))->duration)->toBe($duration);
})->with([
    'success' => ['success', 5000],
    'warning' => ['warning', 5000],
    'info' => ['info', 5000],
    'danger' => ['danger', 0],
]);

test('an unknown toast variant fails', function () {
    expect(fn () => new Toast('Hecho', 'error'))
        ->toThrow(InvalidArgumentException::class, 'Unknown toast variant [error]');
});
