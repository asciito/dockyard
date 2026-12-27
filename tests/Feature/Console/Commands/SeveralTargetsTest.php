<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Warnings;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;

/*
 * The commands that act on a project or an add-on as a whole take several
 * names: DockyardCommand::performOnEach().
 */

beforeEach(function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [...$this->certificateTools(), ...$this->operationLaunches()]);
});

test('a project command runs on each project named, from any folder', function (string $command, string $result) {
    $this->linked('shop', https: false);
    $this->linked('blog', https: false);

    $exitCode = Artisan::call($command, ['slug' => ['shop', 'blog'], '--cwd' => $this->home]);

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toMatch('/^ +shop$.*'.sprintf($result, 'shop').'.*^ +blog$.*'.sprintf($result, 'blog').'/ms');
})->with([
    'up' => ['dockyard:up', '%s is up at'],
    'down' => ['dockyard:down', '%s stopped'],
    'restart' => ['dockyard:restart', '%s restarted'],
    'apply' => ['dockyard:apply', 'configuration applied to %s'],
]);

test('with one project the output does not name it apart', function (array $slugs) {
    $this->linked('shop', https: false);

    Artisan::call('dockyard:down', ['slug' => $slugs]);

    expect(Artisan::output())->toContain('shop stopped.')->not->toMatch('/^ +shop$/m');
})->with(['named once' => [['shop']], 'repeated' => [['shop', 'shop']]]);

test('a project that fails does not stop the rest, and the command fails', function () {
    $this->linked('shop', https: false);
    $this->linked('blog', https: false);
    $this->linked('docs', https: false);
    $this->startOperation(OperationKey::project('blog'));

    $exitCode = Artisan::call('dockyard:down', ['slug' => ['shop', 'blog', 'missing', 'docs']]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toMatch('/^ +shop$.*shop stopped.*^ +blog$.*already working on blog.*^ +missing$.*Project \[missing\] is not registered.*^ +docs$.*docs stopped/ms');
    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '10']);
    $this->assertComposeDidntRun('blog');
    $this->assertComposeRan('docs', ['down', '--remove-orphans', '--timeout', '10']);
});

test('a repeated project runs once', function () {
    $this->linked('shop', https: false);
    $this->linked('blog', https: false);

    $this->artisan('dockyard:down', ['slug' => ['shop', 'blog', 'shop']])->assertSuccessful();

    Process::assertRanTimes(fn (PendingProcess $process) => array_intersect(['shop', 'down'], (array) $process->command) === ['shop', 'down'], 1);
});

test('each project is held only while it is its turn', function () {
    $this->linked('shop', https: false);
    $this->linked('blog', https: false);
    $held = [];
    $this->fakeDocker(results: [$this->dockerCommand("*'down'*") => function () use (&$held) {
        $held[] = array_values(array_filter(['shop', 'blog'], fn (string $slug) => FileLock::isHeld(app(Paths::class)->operationLock("project.{$slug}"))));

        return Process::result();
    }]);

    $this->artisan('dockyard:down', ['slug' => ['shop', 'blog']])->assertSuccessful();

    expect($held)->toBe([['shop'], ['blog']])
        ->and(FileLock::isHeld(app(Paths::class)->operationLock('project.blog')))->toBeFalse();
});

test('a warning left by a project that failed is not shown under the next one', function () {
    $this->linked('shop', https: false);
    $this->linked('blog', https: false);
    $this->fakeDocker(results: [$this->dockerCommand("*'shop'*'down'*") => function () {
        app(Warnings::class)->add(Message::raw('Something about shop'));

        return Process::result(errorOutput: 'no such network', exitCode: 1);
    }]);

    $this->artisan('dockyard:down', ['slug' => ['shop', 'blog']])
        ->expectsOutputToContain('no such network')
        ->expectsOutputToContain('blog stopped.')
        ->doesntExpectOutputToContain('Something about shop')
        ->assertFailed();
});

test('the app cannot run an operation on several targets: nothing runs and the operation ends failed', function (string $command, array $arguments, OperationKey $key) {
    $this->linked('shop', https: false);
    $this->linked('blog', https: false);
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    app(Dockyard::class)->createAddon(AddonType::MySql, 'db');

    $this->artisan($command, [...$arguments, '--operation' => $key->value()])
        ->expectsOutputToContain('--operation works on exactly one target, and 2 were given.')
        ->assertFailed();

    $operation = app(Operations::class)->state($key);
    expect($operation->failed())->toBeTrue()
        ->and($operation->running)->toBeFalse()
        ->and($operation->message?->english())->toBe('--operation works on exactly one target, and 2 were given.');

    foreach (['shop', 'blog', 'dockyard-addon-cache', 'dockyard-addon-db'] as $composeProject) {
        $this->assertComposeDidntRun($composeProject);
    }
})->with([
    'projects' => ['dockyard:down', ['slug' => ['shop', 'blog']], OperationKey::project('shop')],
    'add-ons' => ['dockyard:addon', ['action' => 'down', 'addon' => ['cache', 'db']], OperationKey::addon('cache')],
]);

test('an add-on action runs on each add-on named, and one that fails does not stop the rest', function (string $action, string $result) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    app(Dockyard::class)->createAddon(AddonType::MySql, 'db');

    $exitCode = Artisan::call('dockyard:addon', ['action' => $action, 'addon' => ['cache', 'nope', 'db']]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toMatch("/^ +cache$.*cache {$result}.*^ +nope$.*No add-on is named \[nope\].*^ +db$.*db {$result}/ms");
})->with([
    'up' => ['up', 'is running'],
    'down' => ['down', 'stopped'],
    'restart' => ['restart', 'restarted'],
]);

test('an add-on named by its key and by its name runs once', function () {
    $addon = app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    $addon->update(['name' => 'sessions']);

    $this->artisan('dockyard:addon', ['action' => 'down', 'addon' => ['cache', 'sessions']])
        ->expectsOutputToContain('sessions stopped.')
        ->assertSuccessful();

    Process::assertRanTimes(fn (PendingProcess $process) => in_array('down', (array) $process->command, true), 1);
});

test('an add-on action without a name fails', function () {
    $this->artisan('dockyard:addon', ['action' => 'up'])
        ->expectsOutputToContain('No add-on is named [].')
        ->assertFailed();
});

test('an add-on action that takes one name refuses more, and does nothing', function (array $arguments) {
    app(Dockyard::class)->createAddon(AddonType::Redis, 'cache');
    app(Dockyard::class)->createAddon(AddonType::MySql, 'db');

    $this->artisan('dockyard:addon', $arguments)
        ->expectsOutputToContain("`addon {$arguments['action']}` does not take several names: only up, down and restart do.")
        ->assertFailed();

    expect(app(Dockyard::class)->addons())->toHaveCount(2);
    $this->assertComposeDidntRun('dockyard-addon-cache');
})->with([
    'list' => [['action' => 'list', 'addon' => ['cache', 'db']]],
    'show' => [['action' => 'show', 'addon' => ['cache', 'db']]],
    'create' => [['action' => 'create', 'addon' => ['redis', 'redis']]],
    'reset' => [['action' => 'reset', 'addon' => ['cache', 'db'], '--force' => true]],
    'remove' => [['action' => 'remove', 'addon' => ['cache', 'db']]],
    'remove with purge' => [['action' => 'remove', 'addon' => ['cache', 'db'], '--purge' => true, '--force' => true]],
]);
