<?php

use App\Dockyard\Host\Hardware;
use Illuminate\Support\Facades\Process;

test('the cores and the memory are what macOS says', function () {
    $this->fakeDocker(results: [
        "*'hw.ncpu'*" => Process::result("10\n"),
        "*'hw.memsize'*" => Process::result("17179869184\n"),
    ]);

    $hardware = app(Hardware::class);

    expect($hardware->cores())->toBe(10)
        ->and($hardware->memory())->toBe(16);
});

test('a Mac that does not say has no cores nor memory', function () {
    $this->fakeDocker(results: ["'sysctl' *" => Process::result(exitCode: 1)]);

    $hardware = app(Hardware::class);

    expect($hardware->cores())->toBe(0)
        ->and($hardware->memory())->toBe(0);
});

test('the free disk is the one of the volume that holds the dockyard home, even before it exists', function () {
    expect(app(Hardware::class)->freeDisk())->toBeGreaterThan(0);
});
