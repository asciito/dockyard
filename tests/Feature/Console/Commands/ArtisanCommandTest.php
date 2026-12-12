<?php

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running']],
        results: ["*'exec'*" => Process::result(exitCode: 3)],
    );
});

test('artisan runs in the container folder of the project from any subfolder', function () {
    $path = $this->linked('shop', compose: $this->mountedCompose(), files: ['artisan' => '', 'app/Models/User.php' => '<?php'])->path;

    $this->artisan('dockyard:artisan', ['args' => ['migrate', '--force'], '--cwd' => $path.'/app/Models', '--no-tty' => true])
        ->assertExitCode(3);

    $this->assertComposeRan('shop', ['exec', '-T', '--workdir', '/var/www/html', 'web', 'php', 'artisan', 'migrate', '--force']);
});

test('artisan refuses projects without an artisan file', function () {
    $path = $this->linked('docs', compose: $this->mountedCompose())->path;

    $this->artisan('dockyard:artisan', ['args' => ['about'], '--cwd' => $path, '--no-tty' => true])
        ->expectsOutputToContain('docs is not a Laravel project')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('exec', (array) $p->command, true));
});

test('artisan runs as user 0 when asked', function () {
    $path = $this->linked('shop', compose: $this->mountedCompose(), files: ['artisan' => ''])->path;

    $this->artisan('dockyard:artisan', ['args' => ['about'], '--cwd' => $path, '--user' => '0', '--no-tty' => true])
        ->assertExitCode(3);

    $this->assertComposeRan('shop', ['exec', '-T', '--user', '0', '--workdir', '/var/www/html', 'web', 'php', 'artisan', 'about']);
});

test('artisan looks for a service named 0 instead of falling back to the web one', function () {
    $path = $this->linked('shop', compose: $this->mountedCompose(), files: ['artisan' => ''])->path;

    $this->artisan('dockyard:artisan', ['args' => ['about'], '--cwd' => $path, '--service' => '0', '--no-tty' => true])
        ->expectsOutputToContain('no [0] service')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('exec', (array) $p->command, true));
});
