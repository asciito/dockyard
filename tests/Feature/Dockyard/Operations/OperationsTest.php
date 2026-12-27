<?php

use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Warnings;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->fakeDocker(results: $this->operationLaunches("4242\n"));
});

test('dispatch starts the log with the time and the label', function () {
    $this->travelTo('2026-12-04 10:00:01');

    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    expect(file_get_contents(app(Paths::class)->log('project.shop')))->toBe("[10:00:01] Starting\n");
});

test('dispatch records a running operation with its label and start', function () {
    $this->travelTo('2026-12-04 10:00:01');

    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    expect(json_decode(file_get_contents(app(Paths::class)->operation('project.shop')), true))->toBe([
        'running' => true,
        'label' => 'Starting',
        'started_at' => '2026-12-04T10:00:01+00:00',
    ]);
});

test('dispatch runs the artisan command detached with the operation key before its arguments', function () {
    $operations = app(Operations::class);

    $operations->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', '--', 'shop']);

    Process::assertRan(fn (PendingProcess $p) => $p->command === [
        'sh', '-c', 'set -m; log="$1"; shift; nohup "$@" >>"$log" 2>&1 </dev/null & echo $!',
        'sh', app(Paths::class)->log('project.shop'), ...$operations->artisan(['dockyard:up', '--operation=project:shop', '--', 'shop']),
    ]);
});

test('background operations receive the dockyard and user home', function () {
    $this->setHostEnvironment(['HOME' => '/Users/jane']);

    app(Operations::class)->dispatch(OperationKey::router(), OperationLabel::StartingRouter, ['dockyard:router', 'up']);

    Process::assertRan(fn (PendingProcess $p) => $p->environment === ['DOCKYARD_HOME' => app(Paths::class)->home(), 'HOME' => '/Users/jane']);
});

test('dispatch does not start an operation that is already running', function () {
    $this->startOperation(OperationKey::project('shop'));

    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Stopping, ['dockyard:down', 'shop']);

    Process::assertNothingRan();
    expect(app(Operations::class)->state(OperationKey::project('shop'))->label)->toBe(OperationLabel::Starting);
});

test('a project named like the router has its own operation', function () {
    $this->startOperation(OperationKey::router(), OperationLabel::StartingRouter);

    app(Operations::class)->dispatch(OperationKey::project('router'), OperationLabel::Starting, ['dockyard:up', '--', 'router']);

    expect(app(Operations::class)->state(OperationKey::project('router'))->label)->toBe(OperationLabel::Starting)
        ->and(app(Operations::class)->state(OperationKey::router())->label)->toBe(OperationLabel::StartingRouter);
});

test('finishing an operation keeps its label and records the result', function () {
    $this->travelTo('2026-12-04 10:00:01');
    $operations = app(Operations::class);
    $this->startOperation(OperationKey::project('shop'));

    $operations->finish(OperationKey::project('shop'), false, new Message('Port 8080 is already allocated'));

    $state = $operations->state(OperationKey::project('shop'));
    expect($state->running)->toBeFalse()
        ->and($state->label)->toBe(OperationLabel::Starting)
        ->and($state->successful)->toBeFalse()
        ->and($state->message?->english())->toBe('Port 8080 is already allocated')
        ->and($state->finishedAt->toIso8601String())->toBe('2026-12-04T10:00:01+00:00');
});

test('an operation whose process ended without reporting reads as failed', function () {
    $this->startOperation(OperationKey::project('shop'));

    $this->endOperationProcess(OperationKey::project('shop'));

    $operation = app(Operations::class)->state(OperationKey::project('shop'));
    expect($operation->running)->toBeFalse()
        ->and($operation->successful)->toBeFalse()
        ->and($operation->message?->english())->toBe('The operation stopped unexpectedly. Check the log.');
});

test('a process id that belongs to a live process does not keep a dead operation running', function () {
    // A PID can be reused after a restart: only the lock tells.
    app(Paths::class)->ensure();
    file_put_contents(app(Paths::class)->operation('project.shop'), json_encode(['running' => true, 'label' => 'Starting', 'pid' => getmypid()]));

    expect(app(Operations::class)->running(OperationKey::project('shop')))->toBeFalse();
});

test('reading the state of a dead operation writes nothing', function () {
    $this->startOperation(OperationKey::project('shop'));
    $this->endOperationProcess(OperationKey::project('shop'));
    $before = file_get_contents(app(Paths::class)->operation('project.shop'));

    app(Operations::class)->state(OperationKey::project('shop'));
    app(Operations::class)->state(OperationKey::addon('mysql'));

    expect(file_get_contents(app(Paths::class)->operation('project.shop')))->toBe($before)
        ->and(app(Paths::class)->operationLock('addon.mysql'))->not->toBeFile();
});

test('an operation whose process has not taken its lock yet is still running', function () {
    $this->freezeTime();
    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    $this->travel(14)->seconds();

    expect(app(Operations::class)->running(OperationKey::project('shop')))->toBeTrue();
});

test('an operation whose process never took its lock reads as failed after a while', function () {
    $this->freezeTime();
    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    $this->travel(16)->seconds();

    expect(app(Operations::class)->state(OperationKey::project('shop'))->failed())->toBeTrue();
});

test('startOperation() leaves what dispatch leaves once its process takes the lock', function () {
    $this->freezeTime();
    $operations = app(Operations::class);
    $paths = app(Paths::class);
    $key = OperationKey::project('shop');

    $left = fn () => [
        'stored' => json_decode(file_get_contents($paths->operation($key->fileName())), true),
        'state' => $operations->state($key)->toArray(),
        'running' => $operations->running($key),
        'locked' => FileLock::isHeld($paths->operationLock($key->fileName())),
        'log' => $operations->log($key),
    ];

    $operations->dispatch($key, OperationLabel::Starting, ['dockyard:up', 'shop']);
    $lock = $operations->claim($key);
    $dispatched = $left();
    $lock?->release();
    $operations->forget($key);

    $this->startOperation($key);

    expect($left())->toBe($dispatched);
});

test('dispatch starts again an operation whose process ended without reporting', function () {
    $this->startOperation(OperationKey::project('shop'));
    $this->endOperationProcess(OperationKey::project('shop'));

    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Stopping, ['dockyard:down', 'shop']);

    Process::assertRanTimes(fn (PendingProcess $p) => in_array('dockyard:down', $p->command, true), 1);
    expect(app(Operations::class)->state(OperationKey::project('shop'))->label)->toBe(OperationLabel::Stopping);
});

test('two dispatches of the same operation start one process, and only the first says it did', function () {
    $operations = app(Operations::class);

    expect($operations->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']))->toBeTrue()
        ->and($operations->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']))->toBeFalse();

    Process::assertRanTimes(fn (PendingProcess $p) => in_array('dockyard:up', $p->command, true), 1);
});

test('dispatch does not start an operation while another process holds its lock, and says why', function () {
    Sleep::fake(syncWithCarbon: true);
    $lock = FileLock::acquire(app(Paths::class)->operationLock('project.shop'));

    $launched = app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop'], target: 'queue');

    expect($launched)->toBeFalse();
    Process::assertNothingRan();
    $operation = app(Operations::class)->state(OperationKey::project('shop'));

    expect($operation)
        ->failed()->toBeTrue()
        ->label->toBe(OperationLabel::Starting)
        ->target->toBe('queue');
    expect($operation->message?->english())->toBe('Another process is already working on this. Try again when it finishes.');
    $lock->release();
});

test('dispatch records a failure when its process cannot be started', function () {
    $this->fakeDocker(results: $this->operationLaunches(''));

    $launched = app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    $operation = app(Operations::class)->state(OperationKey::project('shop'));
    expect($launched)->toBeFalse()
        ->and($operation->running)->toBeFalse()
        ->and($operation->failed())->toBeTrue()
        ->and($operation->label)->toBe(OperationLabel::Starting)
        ->and($operation->message?->english())->toBe('The background process could not be started.');
});

test('the lock of an operation cannot be held while its process is starting', function () {
    $operations = app(Operations::class);
    $operations->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    expect($operations->hold(OperationKey::project('shop')))->toBeNull();
});

test('the process that claims an operation records itself and holds its lock', function () {
    $operations = app(Operations::class);
    $operations->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    $lock = $operations->claim(OperationKey::project('shop'));

    expect($lock)->not->toBeNull()
        ->and($operations->state(OperationKey::project('shop'))->pid)->toBe(getmypid())
        ->and(FileLock::isHeld(app(Paths::class)->operationLock('project.shop')))->toBeTrue();

    $lock->release();
    expect($operations->state(OperationKey::project('shop'))->failed())->toBeTrue();
});

/**
 * Whether the processes started while $lock is held inherit its open file,
 * and with it the lock: a file opened without close-on-exec ("e") is.
 */
function passesLockToChildren(FileLock $lock): bool
{
    $handle = (new ReflectionProperty(FileLock::class, 'handle'))->getValue($lock);

    return ! str_contains(stream_get_meta_data($handle)['mode'], 'e');
}

test('the lock an operation claims ends with its process, not with the processes it starts', function () {
    $operations = app(Operations::class);
    $operations->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    $lock = $operations->claim(OperationKey::project('shop'));

    expect(passesLockToChildren($lock))->toBeFalse();
    $lock->release();
});

test('the lock held without an operation ends with its process, not with the processes it starts', function () {
    $lock = app(Operations::class)->hold(OperationKey::project('shop'));

    expect(passesLockToChildren($lock))->toBeFalse();
    $lock->release();
});

test('an operation cannot be claimed while another process holds its lock', function () {
    Sleep::fake(syncWithCarbon: true);
    $this->startOperation(OperationKey::project('shop'));

    expect(app(Operations::class)->claim(OperationKey::project('shop')))->toBeNull();
});

test('settling orphans records the operations whose process ended as failed', function () {
    $operations = app(Operations::class);
    $this->startOperation(OperationKey::project('shop'));
    $this->endOperationProcess(OperationKey::project('shop'));
    $this->startOperation(OperationKey::addon('mysql'));
    $this->startOperation(OperationKey::router());
    $operations->finish(OperationKey::router(), true, new Message('Router started'));
    file_put_contents(app(Paths::class)->quitRequest(), json_encode(['requested_at' => now()->toIso8601String()]));

    $operations->settleOrphans();

    expect($operations->running(OperationKey::project('shop')))->toBeFalse()
        ->and($operations->state(OperationKey::project('shop'))->successful)->toBeFalse()
        ->and($operations->running(OperationKey::addon('mysql')))->toBeTrue()
        ->and($operations->state(OperationKey::router())->message?->english())->toBe('Router started')
        ->and(app(Paths::class)->quitRequest())->toBeFile();
});

test('wait returns once the operation finishes', function () {
    $operations = app(Operations::class);
    $this->startOperation(OperationKey::project('shop'));
    Sleep::fake(syncWithCarbon: true);
    Sleep::whenFakingSleep(fn () => $operations->finish(OperationKey::project('shop'), true));

    expect($operations->wait(OperationKey::project('shop'), 10))->toBeTrue();

    Sleep::assertSleptTimes(1);
});

test('wait gives up when the operation outlasts the time limit', function () {
    $this->freezeTime();
    $this->startOperation(OperationKey::project('shop'));
    Sleep::fake(syncWithCarbon: true);

    expect(app(Operations::class)->wait(OperationKey::project('shop'), 2))->toBeFalse();

    Sleep::assertSleptTimes(4);
});

test('forgetting an operation removes its state and its log', function () {
    $operations = app(Operations::class);
    $operations->dispatch(OperationKey::project('shop'), OperationLabel::Starting, ['dockyard:up', 'shop']);

    $operations->forget(OperationKey::project('shop'));

    expect(app(Paths::class)->operation('project.shop'))->not->toBeFile()
        ->and(app(Paths::class)->log('project.shop'))->not->toBeFile();
});

test('an operation this process forgot leaves alone a damaged state file another process wrote under its key', function () {
    $operations = app(Operations::class);
    $key = OperationKey::project('shop');
    $file = app(Paths::class)->operation($key->fileName());
    $operations->dispatch($key, OperationLabel::Starting, ['dockyard:up', 'shop']);
    $operations->forget($key);
    file_put_contents($file, '{not json');

    $operations->finish($key, true);

    expect(file_get_contents($file))->toBe('{not json')
        ->and($file.'.damaged')->not->toBeFile()
        ->and(app(Warnings::class)->pull())->toBe([]);
});

test('forgetting an operation whose lock is held keeps another process from taking it', function () {
    $operations = app(Operations::class);
    $lock = $operations->hold(OperationKey::project('shop'));

    $operations->forget(OperationKey::project('shop'));

    expect($lock)->not->toBeNull()
        ->and(FileLock::acquire(app(Paths::class)->operationLock('project.shop')))->toBeNull();
});

test('cancelling ends the process of a running operation and records it as cancelled', function () {
    $this->travelTo('2026-12-06 12:03:10');
    $key = OperationKey::project('shop');
    $this->cancellableOperation($key);

    expect(app(Operations::class)->cancel($key))->toBeTrue()
        ->and(app(Operations::class)->state($key))
        ->running->toBeFalse()
        ->cancelled->toBeTrue()
        ->and(app(Operations::class)->log($key))->toEndWith('[12:03:10] Cancelled');
});

test('cancelling leaves alone an operation that is not running', function () {
    $key = OperationKey::project('shop');
    $this->startOperation($key);
    app(Operations::class)->finish($key, true, new Message('shop is running'));
    $this->host->shouldReceive('terminate')->never();

    expect(app(Operations::class)->cancel($key))->toBeFalse()
        ->and(app(Operations::class)->state($key)->successful)->toBeTrue();
});

test('cancelling never ends a process that does not hold the lock of the operation', function () {
    $key = OperationKey::project('shop');
    $this->startOperation($key);
    $this->endOperationProcess($key);
    $this->host->shouldReceive('terminate')->never();

    expect(app(Operations::class)->cancel($key))->toBeFalse();
});

test('cancelling never ends the process of an operation whose lock another process took after it died', function () {
    $key = OperationKey::project('shop');
    $this->startOperation($key);
    $this->endOperationProcess($key);
    $other = FileLock::acquire(app(Paths::class)->operationLock('project.shop'));
    $this->host->shouldReceive('terminate')->never();

    expect(app(Operations::class)->cancel($key))->toBeFalse();
    $other->release();
});

test('holding the lock of an operation whose process died records it as failed', function () {
    $key = OperationKey::project('shop');
    $this->startOperation($key);
    $this->endOperationProcess($key);

    $lock = app(Operations::class)->hold($key);

    expect(JsonFile::read(app(Paths::class)->operation('project.shop')))
        ->running->toBeFalse()
        ->successful->toBeFalse();
    $lock->release();
});

test('an operation that ended on its own while it was being cancelled keeps its result', function () {
    $key = OperationKey::project('shop');
    $this->startOperation($key);
    $this->host->shouldReceive('terminate')->once()->andReturnUsing(function () use ($key) {
        app(Operations::class)->finish($key, true, new Message('shop is running'));
        $this->endOperationProcess($key);
    });

    expect(app(Operations::class)->cancel($key))->toBeFalse()
        ->and(app(Operations::class)->state($key))
        ->successful->toBeTrue()
        ->cancelled->toBeFalse();
});

test('a state whose start is not a timestamp is not an operation that is starting', function (mixed $startedAt) {
    $this->travelTo('2026-12-04 10:00:01');
    app(Paths::class)->ensure();
    file_put_contents(app(Paths::class)->operation('project.shop'), json_encode(['running' => true, 'label' => 'Starting', 'started_at' => $startedAt]));

    $lock = app(Operations::class)->hold(OperationKey::project('shop'));

    expect($lock)->not->toBeNull()
        ->and(app(Operations::class)->state(OperationKey::project('shop'))->failed())->toBeTrue();
    $lock->release();
})->with(['empty' => '', 'a word' => 'tomorrow', 'in the future' => '2026-12-05T10:00:01+00:00']);
