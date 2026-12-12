<?php

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Paths;
use App\Models\Project;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Tests\Support\SplitConsoleOutput;

/*
 * The commands the app runs in the background with --operation=<key>. Each
 * reports its outcome to the operation, through DockyardCommand::perform().
 */

beforeEach(function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [...$this->certificateTools(), ...$this->operationLaunches()]);
});

test('a project command succeeds and reports its outcome to the operation', function (string $command, array $options, string $message) {
    $this->linked('shop', https: false);

    $this->artisan($command, ['slug' => 'shop', '--operation' => 'project:shop', ...$options])->assertSuccessful();

    $operation = app(Operations::class)->state(OperationKey::project('shop'));

    expect($operation->successful)->toBeTrue()
        ->and($operation->message?->english())->toBe($message);
})->with([
    'up' => ['dockyard:up', [], 'shop is running'],
    'down' => ['dockyard:down', [], 'shop stopped'],
    'restart' => ['dockyard:restart', [], 'shop restarted'],
    'secure' => ['dockyard:secure', [], 'HTTPS enabled for shop'],
    'secure off' => ['dockyard:secure', ['--off' => true], 'HTTPS disabled for shop'],
    'apply' => ['dockyard:apply', [], 'Custom Caddy configuration applied to shop'],
    'update' => ['dockyard:update', ['--name' => 'Tienda'], 'Tienda updated'],
]);

test('a project command that ends with a warning shows it and reports it to the operation', function () {
    $this->linked('shop');
    $this->installCa();
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [...$this->cancelledTrustDialog(), ...$this->certificateTools()]);

    $this->artisan('dockyard:up', ['slug' => 'shop', '--operation' => 'project:shop'])
        ->expectsOutputToContain('Trusting the certificate authority was cancelled.')
        ->assertSuccessful();

    $operation = app(Operations::class)->state(OperationKey::project('shop'));

    expect($operation->successful)->toBeTrue()
        ->and($operation->message?->english())->toBe('shop is running')
        ->and(inEnglish($operation->warnings))->toBe(['The certificate is ready, but browsers will warn until macOS trusts the local CA. Trusting the certificate authority was cancelled. Retry from Settings → Trust, or run `dockyard ca`.']);
});

test('a project command holds the lock of its operation while it runs and records its process', function () {
    $this->linked('shop', https: false);
    $lock = app(Paths::class)->operationLock('project.shop');
    $heldWhileRunning = [];
    $this->fakeDocker(results: [
        $this->dockerCommand() => function () use ($lock, &$heldWhileRunning) {
            $heldWhileRunning[] = FileLock::isHeld($lock);

            return Process::result();
        },
        ...$this->operationLaunches(),
    ]);
    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Stopping, ['dockyard:down', 'shop']);

    $this->artisan('dockyard:down', ['slug' => 'shop', '--operation' => 'project:shop'])->assertSuccessful();

    expect($heldWhileRunning)->toContain(true)->not->toContain(false)
        ->and(FileLock::isHeld($lock))->toBeFalse()
        ->and(app(Operations::class)->state(OperationKey::project('shop')))
        ->pid->toBe(getmypid())
        ->successful->toBeTrue();
});

test('a project command does not run while another process holds the lock of its operation', function () {
    Sleep::fake(syncWithCarbon: true);
    $this->linked('shop', https: false);
    $this->startOperation(OperationKey::project('shop'));

    $this->artisan('dockyard:down', ['slug' => 'shop', '--operation' => 'project:shop'])
        ->expectsOutputToContain('Another process is already working on this.')
        ->assertFailed();

    $this->assertComposeDidntRun('shop');
});

test('a project command that finds its operation running in another process leaves its state alone', function () {
    Sleep::fake(syncWithCarbon: true);
    $this->linked('shop', https: false);
    $this->startOperation(OperationKey::project('shop'));
    $running = app(Operations::class)->state(OperationKey::project('shop'))->toArray();

    $this->artisan('dockyard:down', ['slug' => 'shop', '--operation' => 'project:shop'])->assertFailed();

    expect(app(Operations::class)->state(OperationKey::project('shop'))->toArray())->toBe($running);
});

test('a project command that cannot take the lock of the operation it was started for records why', function () {
    Sleep::fake(syncWithCarbon: true);
    $this->linked('shop', https: false);
    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Stopping, ['dockyard:down', 'shop']);
    $lock = FileLock::acquire(app(Paths::class)->operationLock('project.shop'));

    $this->artisan('dockyard:down', ['slug' => 'shop', '--operation' => 'project:shop'])->assertFailed();

    expect(app(Operations::class)->state(OperationKey::project('shop'))->message?->english())
        ->toBe('Another process is already working on this. Try again when it finishes.');
    $lock->release();
});

test('a project command from the terminal does not change a project the app is working on', function (string $command) {
    $this->linked('shop', https: false);
    $this->startOperation(OperationKey::project('shop'));

    $this->artisan($command, ['slug' => 'shop'])
        ->expectsOutputToContain('Dockyard is already working on shop. Try again when it finishes.')
        ->assertFailed();

    $this->assertComposeDidntRun('shop');
    expect(Project::findBySlug('shop'))->not->toBeNull();
})->with(['dockyard:up', 'dockyard:down', 'dockyard:restart', 'dockyard:secure', 'dockyard:unlink', 'dockyard:apply']);

test('a project command from the terminal does not change a project another command is changing', function () {
    Sleep::fake(syncWithCarbon: true);
    $this->linked('shop', https: false);
    $lock = FileLock::acquire(app(Paths::class)->operationLock('project.shop'));

    $this->artisan('dockyard:down', ['slug' => 'shop'])
        ->expectsOutputToContain('Dockyard is already working on shop.')
        ->assertFailed();

    $this->assertComposeDidntRun('shop');
    $lock->release();
});

test('a project command from the terminal holds the lock of the project while it runs', function () {
    $this->linked('shop', https: false);
    $lock = app(Paths::class)->operationLock('project.shop');
    $heldWhileRunning = [];
    $this->fakeDocker(results: [$this->dockerCommand() => function () use ($lock, &$heldWhileRunning) {
        $heldWhileRunning[] = FileLock::isHeld($lock);

        return Process::result();
    }]);

    $this->artisan('dockyard:down', ['slug' => 'shop'])->assertSuccessful();

    expect($heldWhileRunning)->toContain(true)->not->toContain(false)
        ->and(FileLock::isHeld($lock))->toBeFalse();
});

test('a project command resolves the project from the folder it runs in', function () {
    $path = $this->linked('shop', https: false)->path;

    $this->artisan('dockyard:down', ['--cwd' => $path.'/public'])->expectsOutputToContain('shop stopped.')->assertSuccessful();
});

test('a project command fails with the reason and reports it to the operation', function () {
    $this->artisan('dockyard:up', ['slug' => 'missing', '--operation' => 'project:missing'])
        ->expectsOutputToContain('Project [missing] is not registered.')
        ->assertFailed();

    $operation = app(Operations::class)->state(OperationKey::project('missing'));

    expect($operation->failed())->toBeTrue()
        ->and($operation->message?->english())->toBe('Project [missing] is not registered.');
});

test('a command refuses to run on a database newer than the app and reports it to the operation', function () {
    $this->registryDatabaseFromNewerVersion();

    $this->artisan('dockyard:up', ['slug' => 'shop', '--operation' => 'project:shop'])
        ->expectsOutputToContain('This copy of Dockyard is older than its database.')
        ->assertFailed();

    expect(app(Operations::class)->state(OperationKey::project('shop'))->toArray())->toMatchArray(['successful' => false]);
    $this->assertComposeDidntRun('shop');
});

test('a project command refuses an operation key that is not a name', function () {
    $this->linked('shop');
    $this->fakeDocker();

    $this->artisan('dockyard:up', ['slug' => 'shop', '--operation' => '../../x'])
        ->expectsOutputToContain('[../../x] is not a valid operation key.')
        ->assertFailed();

    $this->assertComposeDidntRun('shop');
});

test('a project whose compose file is gone fails and points to link', function () {
    $path = $this->linked('shop', https: false)->path;
    unlink($path.'/compose.yaml');

    $this->artisan('dockyard:up', ['slug' => 'shop', '--operation' => 'project:shop'])
        ->expectsOutputToContain('Run `dockyard link` to register this folder with a generated compose file.')
        ->assertFailed();

    expect(app(Operations::class)->state(OperationKey::project('shop'))->successful)->toBeFalse();
});

test('an unexpected error is reported and fails the operation', function () {
    Exceptions::fake();
    $this->linked('shop', https: false);
    $this->fakeDocker(results: ["*'down'*" => fn () => throw new RuntimeException('Docker socket vanished')]);

    $this->artisan('dockyard:down', ['slug' => 'shop', '--operation' => 'project:shop'])
        ->expectsOutputToContain('Docker socket vanished')
        ->assertFailed();

    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Docker socket vanished');
    $state = app(Operations::class)->state(OperationKey::project('shop'));
    expect($state->message?->english())->toBe("Dockyard ran into an unexpected problem:\nDocker socket vanished")
        ->and($state->failure())->not->toContain('Docker socket vanished');
});

test('secure --regenerate issues a new certificate for a project with https', function () {
    $this->linked('shop');
    $this->installCertificate();
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [...$this->certificateTools(), ...$this->operationLaunches()]);

    $this->artisan('dockyard:secure', ['slug' => 'shop', '--regenerate' => true, '--operation' => 'project:shop'])->assertSuccessful();

    $paths = app(Paths::class);
    Process::assertRan(fn ($p) => $p->command === [config('dockyard.mkcert_binary'), '-cert-file', $paths->certificate('shop'), '-key-file', $paths->certificateKey('shop'), 'shop.localhost', '*.shop.localhost']);
    expect(app(Operations::class)->state(OperationKey::project('shop'))->message?->english())->toBe('HTTPS enabled for shop');
});

test('secure --regenerate on a project without https only removes the certificate', function () {
    $this->linked('shop', https: false);
    $this->installCertificate();

    $this->artisan('dockyard:secure', ['slug' => 'shop', '--regenerate' => true, '--operation' => 'project:shop'])->assertSuccessful();

    expect(app(Paths::class)->certificate('shop'))->not->toBeFile()
        ->and(app(Operations::class)->state(OperationKey::project('shop'))->message?->english())->toBe('HTTPS disabled for shop');
});

test('secure refuses --off together with --regenerate and leaves the certificate alone', function () {
    $this->linked('shop', https: true);
    $this->installCertificate();

    $this->artisan('dockyard:secure', ['slug' => 'shop', '--off' => true, '--regenerate' => true])
        ->expectsOutputToContain('Choose --off or --regenerate, not both.')
        ->assertFailed();

    expect(app(Paths::class)->certificate('shop'))->toBeFile()
        ->and(Project::findBySlugOrFail('shop')->https)->toBeTrue();
});

test('a command stops with what sqlite reports and points to the app', function () {
    $this->unreadableRegistryDatabase();

    $this->artisan('dockyard:up', ['slug' => 'shop', '--operation' => 'project:shop'])
        ->expectsOutputToContain('file is not a database')
        ->assertFailed();

    $operation = app(Operations::class)->state(OperationKey::project('shop'));

    expect($operation)
        ->successful->toBeFalse();
    expect($operation->message?->english())->toContain('Open the Dockyard app to restore a backup or start with an empty one.');
});

test('with --json the warnings go to stderr and the output stays json', function () {
    $this->linked('shop', https: false);
    file_put_contents($this->home.'/config.json', '{not json');
    $output = new SplitConsoleOutput;

    $exitCode = Artisan::call('dockyard:list', ['--json' => true], $output);

    expect($exitCode)->toBe(0)
        ->and(json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR))->sequence(fn ($project) => $project->slug->toBe('shop'))
        ->and($output->errors())->toContain('could not be read, so Dockyard used the defaults.');
});

test('with --json a failure goes to stderr and leaves the output empty', function () {
    $output = new SplitConsoleOutput;

    $exitCode = Artisan::call('dockyard:addon', ['action' => 'show', 'addon' => 'missing', '--json' => true], $output);

    expect($exitCode)->toBe(1)
        ->and($output->fetch())->toBe('')
        ->and($output->errors())->toContain('No add-on is named [missing].');
});

test('every dockyard command describes itself, its arguments and its options', function () {
    $undescribed = collect(Artisan::all())
        ->filter(fn ($command, string $name) => str_starts_with($name, 'dockyard:'))
        ->flatMap(function ($command, string $name) {
            $definition = $command->getDefinition();
            $inputs = [...$definition->getArguments(), ...$definition->getOptions()];

            return collect($inputs)
                ->filter(fn (InputArgument|InputOption $input) => trim($input->getDescription()) === '')
                ->map(fn (InputArgument|InputOption $input) => "{$name} {$input->getName()}")
                ->when(trim($command->getDescription()) === '', fn ($missing) => $missing->push($name));
        });

    expect($undescribed->values()->all())->toBe([]);
});

test('with docker down a project does not start, and the error says what to do in each mode', function (bool $managed, string $error) {
    if ($managed) {
        $this->useDockyardMachine();
    }

    $this->fakeDocker();
    $this->linked('shop');
    $this->fakeDocker(results: ["*'version'*" => Process::result(exitCode: 1)]);

    $this->artisan('dockyard:up', ['slug' => 'shop'])
        ->expectsOutputToContain($error)
        ->assertFailed();

    $this->assertComposeDidntRun('shop');
    $this->assertComposeDidntRun('dockyard');
})->with([
    'the user\'s docker' => [false, 'Docker is not responding. Start Docker Desktop, OrbStack or Colima and try again.'],
    'the dockyard machine' => [true, 'The Dockyard machine is not running. Open Dockyard to start it.'],
]);

test('a command stops with what sqlite reports when the registry cannot be updated', function () {
    config(['database.connections.dockyard.database' => null, 'database.connections.dockyard.busy_timeout' => 1]);
    DB::purge(DockyardDatabase::CONNECTION);
    File::ensureDirectoryExists($this->home);
    $writer = new PDO('sqlite:'.$this->home.'/dockyard.sqlite');
    $writer->exec('PRAGMA journal_mode = wal; BEGIN IMMEDIATE');

    $this->artisan('dockyard:up', ['slug' => 'shop', '--operation' => 'project:shop'])
        ->expectsOutputToContain('database is locked')
        ->assertFailed();

    expect(app(Operations::class)->state(OperationKey::project('shop'))->successful)->toBeFalse();
});
