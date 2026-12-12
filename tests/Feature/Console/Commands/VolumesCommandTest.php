<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker(results: ["*'volume' 'ls'*" => Process::result(
        $this->dockerVolumeLsOutput(['blog_node_modules' => ['com.docker.compose.project' => 'blog', 'dev.dockyard.generated' => 'true'], 'dockyard-addon-old-data' => ['com.docker.compose.project' => 'dockyard-addon-old']]),
    )]);
});

test('volumes lists the leftover volumes and who left them', function () {
    $this->artisan('dockyard:volumes')
        ->expectsOutputToContain('blog_node_modules')
        ->expectsOutputToContain('add-on old')
        ->assertSuccessful();
});

test('volumes remove asks before deleting the data', function () {
    $this->artisan('dockyard:volumes', ['action' => 'remove', 'volume' => ['blog_node_modules']])
        ->expectsConfirmation('Delete these volumes and their data?', 'no')
        ->expectsOutputToContain('Nothing was deleted.')
        ->assertSuccessful();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('rm', (array) $p->command, true));
});

test('volumes remove refuses without asking when its input is piped', function () {
    $this->host->shouldReceive('stdinIsTerminal')->andReturn(false);

    $this->artisan('dockyard:volumes', ['action' => 'remove', 'volume' => ['blog_node_modules']])
        ->expectsOutputToContain('Run it again with --force to go ahead.')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('rm', (array) $p->command, true));
});

test('volumes remove --all deletes every leftover volume', function () {
    $this->artisan('dockyard:volumes', ['action' => 'remove', '--all' => true, '--force' => true])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, -3) === ['volume', 'rm', 'blog_node_modules']);
    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, -3) === ['volume', 'rm', 'dockyard-addon-old-data']);
});

test('volumes remove needs the volumes or --all', function () {
    $this->artisan('dockyard:volumes', ['action' => 'remove', '--force' => true])
        ->expectsOutputToContain('Name the volumes to delete, or use --all.')
        ->assertFailed();
});

test('volumes remove deletes only the volumes named', function () {
    $this->artisan('dockyard:volumes', ['action' => 'remove', 'volume' => ['blog_node_modules'], '--operation' => 'volumes'])->assertSuccessful();

    Process::assertRan(fn (PendingProcess $p) => array_slice((array) $p->command, -3) === ['volume', 'rm', 'blog_node_modules']);
    Process::assertDidntRun(fn (PendingProcess $p) => array_slice((array) $p->command, -3) === ['volume', 'rm', 'dockyard-addon-old-data']);
    expect(app(Operations::class)->state(OperationKey::volumes())->message?->english())->toBe('Deleted blog_node_modules');
});
