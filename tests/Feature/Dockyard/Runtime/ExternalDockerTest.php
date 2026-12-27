<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Runtime\ExternalDocker;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Settings;
use App\Dockyard\Support\HomeDirectory;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

test('a colima of the user\'s shares what its colima.yaml mounts', function () {
    $socket = userColima($this->userHome, 'default', "mounts:\n  - location: ~/code\n    writable: true\n  - location: /Volumes/Work\n");
    userDockerContext($this->userHome, 'colima', $socket);

    expect(app(ExternalDocker::class)->sharedFolders())->toBe([HomeDirectory::user().'/code', '/Volumes/Work']);
});

test('a colima of the user\'s without mounts shares the home, as colima does', function () {
    userDockerContext($this->userHome, 'colima', userColima($this->userHome, 'default', "mounts: []\n"));

    expect(app(ExternalDocker::class)->sharedFolders())->toBe([HomeDirectory::user()]);
});

test('the folders other engines share are not known', function () {
    userDockerContext($this->userHome, 'desktop-linux', "unix://{$this->userHome}/.docker/run/docker.sock");

    expect(app(ExternalDocker::class)->sharedFolders())->toBeNull();
});

test('a colima of the user\'s only reports the changes of files when it is set to', function (string $config, bool $reports) {
    userDockerContext($this->userHome, 'colima', userColima($this->userHome, 'default', $config));

    expect(app(ExternalDocker::class)->reportsFileChanges())->toBe($reports);
})->with([
    'as it comes' => ["mountInotify: false\n", false],
    'without the option' => ["mounts: []\n", false],
    'turned on' => ["mountInotify: true\n", true],
]);

test('other engines are taken to report the changes of files', function () {
    userDockerContext($this->userHome, 'orbstack', "unix://{$this->userHome}/.orbstack/run/docker.sock");

    expect(app(ExternalDocker::class)->reportsFileChanges())->toBeTrue();
});

test('a docker that answers with compose and buildx is usable and finding it never changes the mode', function () {
    $this->fakeDocker();

    expect(app(ExternalDocker::class)->isUsable())->toBeTrue();
    expect(app(Settings::class)->runtimeMode())->toBe(RuntimeMode::External);
});

test('a docker without buildx is not usable', function () {
    $this->fakeDocker(results: ["*'buildx' 'version'*" => Process::result(exitCode: 1)]);

    expect(app(ExternalDocker::class)->isUsable())->toBeFalse();
});

test('the capacity of the user\'s docker is what docker info says', function () {
    $this->fakeDocker(results: ["*'info'*" => Process::result(json_encode(['NCPU' => 6, 'MemTotal' => 8 * 1024 ** 3]))]);

    expect(app(ExternalDocker::class)->capacity())->toBe(['cpus' => 6, 'memory' => 8]);
});

test('a docker that does not answer has no capacity', function () {
    $this->fakeDocker(results: ["*'info'*" => Process::result(exitCode: 1)]);

    expect(app(ExternalDocker::class)->capacity())->toBeNull();
});

test('a colima of the user\'s that does not start in time is reported as a failure', function () {
    userDockerContext($this->userHome, 'colima', userColima($this->userHome, 'default', "cpu: 2\n"));
    $this->fakeDocker(results: [$this->colimaCommand("'start'*") => $this->timesOut()]);

    expect(fn () => app(ExternalDocker::class)->wake())
        ->toThrow(DockyardException::class, 'did not finish within 600 seconds');
});

test('in managed mode the user\'s docker is still asked about the user\'s docker, not the dockyard machine', function () {
    $this->useDockyardMachine();
    $this->fakeDocker(results: ["*'info'*" => Process::result(json_encode(['NCPU' => 6, 'MemTotal' => 8 * 1024 ** 3]))]);

    $external = app(ExternalDocker::class);
    $external->capacity();
    $external->isUsable();

    Process::assertRan(fn (PendingProcess $p) => str_contains($p->command[1] ?? '', 'info'));
    Process::assertDidntRun(fn (PendingProcess $p) => array_key_exists('DOCKER_HOST', $p->environment)
        || array_key_exists('DOCKER_CONFIG', $p->environment));
});
