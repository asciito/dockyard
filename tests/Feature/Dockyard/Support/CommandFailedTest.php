<?php

use App\Dockyard\Exceptions\DockyardException;
use Illuminate\Support\Facades\Process;

test('a failed command reports its error output after the sentence', function () {
    $result = Process::result(output: 'standard', errorOutput: "  port is already allocated\n", exitCode: 1);

    $failure = DockyardException::commandFailed(':name could not be started', $result, ['name' => 'shop']);

    expect($failure->getMessage())->toBe("shop could not be started:\nport is already allocated");
});

test('a failed command falls back to its standard output when the error output is empty', function () {
    $result = Process::result(output: 'no such service', errorOutput: '', exitCode: 1);

    $failure = DockyardException::commandFailed('Docker did not answer', $result);

    expect($failure->getMessage())->toBe("Docker did not answer:\nno such service");
});

test('a failed command with no output reports only the sentence', function () {
    $failure = DockyardException::commandFailed('Docker did not answer', Process::result(exitCode: 1));

    expect($failure->getMessage())->toBe('Docker did not answer.');
});
