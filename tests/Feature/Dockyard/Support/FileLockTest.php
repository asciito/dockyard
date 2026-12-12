<?php

use App\Dockyard\Support\FileLock;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->lockPath = $this->projectFolder('locks').'/task.lock';
});

test('a lock waits for its holder to let it go', function () {
    $holder = FileLock::acquire($this->lockPath);
    Sleep::fake();
    Sleep::whenFakingSleep(fn () => $holder->release());

    $lock = FileLock::acquire($this->lockPath, waitMilliseconds: 1000);

    expect($lock)->toBeInstanceOf(FileLock::class)
        ->and(FileLock::isHeld($this->lockPath))->toBeTrue();
    Sleep::assertSleptTimes(1);
});

test('a lock still held after the wait is refused', function () {
    $holder = FileLock::acquire($this->lockPath);
    $this->freezeTime();
    Sleep::fake(syncWithCarbon: true);

    expect(FileLock::acquire($this->lockPath, waitMilliseconds: 200))->toBeNull()
        ->and(FileLock::isHeld($this->lockPath))->toBeTrue();
    Sleep::assertSleptTimes(4);
});

test('nobody holds the lock of a file that does not exist, and asking does not create it', function () {
    expect(FileLock::isHeld($this->lockPath))->toBeFalse()
        ->and($this->lockPath)->not->toBeFile();
});

test('releasing a lock twice leaves it free', function () {
    $lock = FileLock::acquire($this->lockPath);

    $lock->release();
    $lock->release();

    expect(FileLock::isHeld($this->lockPath))->toBeFalse()
        ->and(FileLock::acquire($this->lockPath))->toBeInstanceOf(FileLock::class);
});
