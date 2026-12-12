<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Hardware;
use App\Dockyard\Runtime\Resources;

/**
 * A Mac with $cores cores, $memory GB of memory and $disk GB free.
 */
function macWith(int $cores, int $memory, int $disk = 500): Hardware
{
    return test()->simulateMac(cores: $cores, memory: $memory, disk: $disk);
}

test('the proposal is half the cores, 4 GB of memory and 100 GB of disk, cut to what the Mac allows', function (Hardware $mac, Resources $proposed) {
    expect(Resources::proposed($mac))->toEqual($proposed);
})->with([
    'a Mac with 4 GB' => [fn () => macWith(4, 4), new Resources(2, 2, 100)],
    'a Mac with 8 GB' => [fn () => macWith(8, 8), new Resources(4, 4, 100)],
    'a Mac with 64 GB' => [fn () => macWith(16, 64), new Resources(8, 4, 100)],
    'a Mac with little free disk' => [fn () => macWith(8, 16, disk: 60), new Resources(4, 4, 60)],
]);

test('values within the limits fit', function () {
    (new Resources(8, 14, 200))->assertFits(macWith(8, 16, disk: 200));
})->throwsNoExceptions();

test('values below the minimum or above what the Mac allows are refused', function (Resources $resources, string $message) {
    expect(fn () => $resources->assertFits(macWith(8, 16, disk: 200)))
        ->toThrow(DockyardException::class, $message);
})->with([
    'one cpu' => [new Resources(1, 4, 100), 'The CPUs of the Dockyard machine must be between 2 and 8 on this Mac.'],
    'more cpus than the Mac' => [new Resources(9, 4, 100), 'The CPUs of the Dockyard machine must be between 2 and 8 on this Mac.'],
    'one GB of memory' => [new Resources(2, 1, 100), 'The memory (GB) of the Dockyard machine must be between 2 and 14 on this Mac.'],
    'all the memory' => [new Resources(2, 16, 100), 'The memory (GB) of the Dockyard machine must be between 2 and 14 on this Mac.'],
    'a small disk' => [new Resources(2, 4, 10), 'The disk (GB) of the Dockyard machine must be between 20 and 200 on this Mac.'],
    'more disk than is free' => [new Resources(2, 4, 300), 'The disk (GB) of the Dockyard machine must be between 20 and 200 on this Mac.'],
]);

test('the disk of a machine that exists never shrinks', function () {
    expect(fn () => (new Resources(2, 4, 80))->assertFits(macWith(8, 16), currentDisk: 100))
        ->toThrow(DockyardException::class, 'The disk of the Dockyard machine cannot shrink: it has 100 GB.');
});

test('each value out of range is named by its field, for a form to mark it', function () {
    $problems = (new Resources(1, 4, 900))->problems(macWith(8, 16));

    expect(array_keys($problems))->toBe(['cpus', 'disk'])
        ->and($problems['cpus']->english())->toBe('Must be between 2 and 8.')
        ->and((new Resources(4, 4, 100))->problems(macWith(8, 16)))->toBe([]);
});

test('a Mac below the minimums cannot use the managed mode', function (Hardware $mac) {
    expect(fn () => Resources::assertEnough($mac))
        ->toThrow(DockyardException::class, 'This Mac cannot run the Dockyard machine: it needs at least 2 cores, 4 GB of memory and 20 GB of free disk.');
})->with([
    'one core' => [fn () => macWith(1, 16)],
    'three GB of memory' => [fn () => macWith(8, 3)],
    'ten GB of free disk' => [fn () => macWith(8, 16, disk: 10)],
]);

test('resources come back from config.json only when they are whole numbers', function () {
    expect(Resources::fromSettings(['cpu' => 4, 'memory' => 4, 'disk' => 100]))->toEqual(new Resources(4, 4, 100))
        ->and(Resources::fromSettings(['cpu' => '4', 'memory' => 4, 'disk' => 100]))->toBeNull()
        ->and(Resources::fromSettings(null))->toBeNull();
});
