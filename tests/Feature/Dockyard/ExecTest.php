<?php

use App\Dockyard\Docker\Docker;
use App\Dockyard\Dockyard;
use App\Dockyard\Support\TerminalMode;

beforeEach(function () {
    $this->fakeDocker(containers: ['shop' => ['web' => 'running']]);
    $this->setHostEnvironment(['TERM' => 'xterm-ghostty', 'COLORTERM' => 'truecolor']);

    // A terminal cannot be attached under test: capture what would run in it.
    $docker = Mockery::mock(Docker::class, [$this->dockerBinary, []])->makePartial();
    $docker->shouldReceive('composeAttached')->andReturnUsing(function (string $composeProject, array $files, array $args, string $cwd, TerminalMode $terminal) {
        $this->attached = ['args' => $args, 'tty' => $terminal === TerminalMode::Attached];

        return 0;
    });
    $this->instance(Docker::class, $docker);
});

test('an attached shell keeps the terminal colors and loads the dockyard profile', function () {
    $project = $this->linked('shop', compose: $this->mountedCompose(), files: ['artisan' => '']);

    app(Dockyard::class)->exec($project, [], terminal: TerminalMode::Attached);

    expect($this->attached['tty'])->toBeTrue();
    expect(array_slice($this->attached['args'], 0, 8))->toBe(['exec', '--env', 'TERM=xterm-256color', '--env', 'COLORTERM=truecolor', 'web', 'sh', '-c']);
    expect(end($this->attached['args']))->toContain('exec bash --rcfile "$rc"');
});
