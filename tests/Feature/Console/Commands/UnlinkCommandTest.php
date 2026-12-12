<?php

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->fakeDocker(containers: ['dockyard' => ['caddy' => 'running']], results: [...$this->certificateTools(), ...$this->operationLaunches()]);
});

test('unlink removes the project and stops it', function () {
    $this->linked('shop', https: false);

    $this->artisan('dockyard:unlink', ['slug' => 'shop'])
        ->expectsOutputToContain('shop is no longer managed by Dockyard.')
        ->assertSuccessful();

    expect(app(Dockyard::class)->project('shop'))->toBeNull();
    $this->assertComposeRan('shop', ['down', '--remove-orphans', '--timeout', '5'], files: []);
});

test('unlink as an operation leaves nothing of the project behind', function () {
    $this->linked('shop', https: false);
    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Removing, ['dockyard:unlink', '--', 'shop']);

    $this->artisan('dockyard:unlink', ['slug' => 'shop', '--operation' => 'project:shop'])->assertSuccessful();

    expect(app(Dockyard::class)->project('shop'))->toBeNull()
        ->and(app(Paths::class)->operation('project.shop'))->not->toBeFile()
        ->and(app(Paths::class)->log('project.shop'))->not->toBeFile();
});

test('an unlink that docker cannot carry out reports it to the operation', function () {
    $this->linked('shop', https: false);
    $this->fakeDocker(results: ["*'down'*" => Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1), ...$this->operationLaunches()]);
    app(Operations::class)->dispatch(OperationKey::project('shop'), OperationLabel::Removing, ['dockyard:unlink', '--', 'shop']);

    $this->artisan('dockyard:unlink', ['slug' => 'shop', '--operation' => 'project:shop'])->assertFailed();

    expect(app(Dockyard::class)->project('shop'))->not->toBeNull()
        ->and(app(Operations::class)->state(OperationKey::project('shop')))
        ->successful->toBeFalse();
});

test('unlink with keep running leaves the containers alone', function () {
    $this->linked('shop', https: false);

    $this->artisan('dockyard:unlink', ['slug' => 'shop', '--keep-running' => true])->assertSuccessful();

    $this->assertComposeDidntRun('shop', 'down');
});

test('unlink asks before deleting the volumes of a generated compose', function (string $answer, bool $removed) {
    $this->linkedWithGeneratedCompose('docs');

    $this->artisan('dockyard:unlink', ['slug' => 'docs'])
        ->expectsOutputToContain('removing it also deletes its volumes and images')
        ->expectsConfirmation('Remove docs and delete its data?', $answer)
        ->assertSuccessful();

    expect(app(Dockyard::class)->project('docs') === null)->toBe($removed);
    $removed || $this->assertComposeDidntRun('docs', 'down');
})->with(['confirmed' => ['yes', true], 'declined' => ['no', false]]);

test('unlink of a generated compose without a terminal needs force', function () {
    $this->linkedWithGeneratedCompose('docs');

    $this->artisan('dockyard:unlink', ['slug' => 'docs', '--no-interaction' => true])
        ->expectsOutputToContain('Run it again with --force to go ahead.')
        ->assertFailed();

    expect(app(Dockyard::class)->project('docs'))->not->toBeNull();
    $this->assertComposeDidntRun('docs', 'down');
});

test('unlink of a generated compose does not ask when forced or run by the app', function (array $options) {
    $this->linkedWithGeneratedCompose('docs');

    $this->artisan('dockyard:unlink', ['slug' => 'docs', '--no-interaction' => true, ...$options])->assertSuccessful();

    expect(app(Dockyard::class)->project('docs'))->toBeNull();
    $this->assertComposeRan('docs', ['down', '--remove-orphans', '--timeout', '5', '--volumes', '--rmi', 'local'], files: []);
})->with([
    'forced' => [['--force' => true]],
    'run by the app' => [['--operation' => 'project:docs']],
]);

test('unlink does not ask when it deletes no data', function (bool $generated, array $options) {
    $generated ? $this->linkedWithGeneratedCompose('docs') : $this->linked('docs', https: false);

    $this->artisan('dockyard:unlink', ['slug' => 'docs', '--no-interaction' => true, ...$options])->assertSuccessful();

    expect(app(Dockyard::class)->project('docs'))->toBeNull();
})->with([
    'own compose' => [false, []],
    'generated compose kept running' => [true, ['--keep-running' => true]],
]);
