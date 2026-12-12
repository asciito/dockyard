<?php

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running']],
        results: ["*'exec'*" => Process::result(exitCode: 3)],
    );
});

test('exec runs in the project container from any subfolder and returns its exit code', function () {
    $compose = str_replace('    image: nginx', "    image: nginx\n    volumes:\n      - ./:/var/www/html\n      - logs:/var/log", $this->routableCompose(alias: 'shop'));
    $path = $this->linked('shop', compose: $compose, files: ['app/Models/User.php' => '<?php'])->path;

    $this->artisan('dockyard:exec', ['cmd' => ['php', 'artisan', 'migrate', '--force'], '--cwd' => $path.'/app/Models', '--no-tty' => true])
        ->assertExitCode(3);

    $this->assertComposeRan('shop', ['exec', '-T', '--workdir', '/var/www/html/app/Models', 'web', 'php', 'artisan', 'migrate', '--force']);
});

test('exec runs in the service it is given', function () {
    $this->fakeDocker(
        containers: ['shop' => ['web' => 'running', 'db' => 'running']],
        results: ["*'exec'*" => Process::result()],
    );
    $path = $this->linked('shop')->path;

    $this->artisan('dockyard:exec', ['cmd' => ['psql', '-U', 'postgres'], '--cwd' => $path, '--service' => 'db', '--no-tty' => true])
        ->assertSuccessful();

    $this->assertComposeRan('shop', ['exec', '-T', 'db', 'psql', '-U', 'postgres']);
    Process::assertDidntRun(fn (PendingProcess $p) => in_array('exec', (array) $p->command, true) && in_array('web', (array) $p->command, true));
});

test('exec refuses a folder that only shares the name of a project', function () {
    $this->linked('shop');

    $this->artisan('dockyard:exec', ['--cwd' => $this->projectFolder('elsewhere/shop'), '--no-tty' => true])
        ->expectsOutputToContain('not a Dockyard project')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('exec', (array) $p->command, true));
});

test('exec refuses a service that cannot run the command', function (string $service, string $reason) {
    $path = $this->linked('shop')->path;

    $this->artisan('dockyard:exec', ['--cwd' => $path, '--service' => $service, '--no-tty' => true])
        ->expectsOutputToContain($reason)
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('exec', (array) $p->command, true));
})->with([
    'a stopped service' => ['db', 'is not running'],
    'an unknown service' => ['nope', 'no [nope] service'],
]);

test('exec runs as user 0 when asked', function () {
    $path = $this->linked('shop')->path;

    $this->artisan('dockyard:exec', ['cmd' => ['id'], '--cwd' => $path, '--user' => '0', '--no-tty' => true])
        ->assertExitCode(3);

    $this->assertComposeRan('shop', ['exec', '-T', '--user', '0', 'web', 'id']);
});

test('exec looks for a service named 0 instead of falling back to the web one', function () {
    $path = $this->linked('shop')->path;

    $this->artisan('dockyard:exec', ['cmd' => ['id'], '--cwd' => $path, '--service' => '0', '--no-tty' => true])
        ->expectsOutputToContain('no [0] service')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('exec', (array) $p->command, true));
});
