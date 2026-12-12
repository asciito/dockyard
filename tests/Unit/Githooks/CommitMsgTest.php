<?php

use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->messageFile = $this->projectFolder('commit').'/COMMIT_EDITMSG';
});

/**
 * Run `.githooks/commit-msg` on a message written to $file, as git does
 * before a commit.
 */
function checkCommitMessage(string $file, string $message): Process
{
    file_put_contents($file, $message);

    $process = new Process(['sh', dirname(__DIR__, 3).'/.githooks/commit-msg', $file]);
    $process->run();

    return $process;
}

it('accepts a conventional commit message', function () {
    expect(checkCommitMessage($this->messageFile, "fix: check commit messages\n\nA short body.\n")->isSuccessful())->toBeTrue();
});

it('rejects an AI co-author even after a backslash escape in the body', function () {
    $process = checkCommitMessage($this->messageFile, "fix: a thing\n\nUse \\c to stop the output.\nCo-Authored-By: Claude <noreply@anthropic.com>\n");

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getErrorOutput())->toContain('Co-Authored-By from an AI');
});

it('rejects a generated-with attribution line', function (string $line) {
    $process = checkCommitMessage($this->messageFile, "fix: a thing\n\n{$line}\n");

    expect($process->isSuccessful())->toBeFalse()
        ->and($process->getErrorOutput())->toContain('Generated with');
})->with([
    'Generated with [Claude Code](https://claude.com/claude-code)',
    '🤖 Generated with [Claude Code](https://claude.com/claude-code)',
    'indented' => '    Generated with [Claude Code](https://claude.com/claude-code)',
    'list bullet' => '- Generated with [Claude Code](https://claude.com/claude-code)',
]);

it('accepts a message that only mentions what files are generated with', function (string $message) {
    expect(checkCommitMessage($this->messageFile, $message)->isSuccessful())->toBeTrue();
})->with([
    'subject' => "docs: explain which files are generated with stubs\n",
    'body' => "docs: explain the stubs\n\nThe overrides are generated with stubs.\n",
]);
