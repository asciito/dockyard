<?php

use App\Dockyard\Dockyard;
use App\Models\Project;

/*
 * The project list shows every project's stack on each render: it is kept in
 * the database and detected again only when the folder's manifests change,
 * instead of reading composer.lock and the other manifests every time.
 */

const WORDPRESS_STACK = [
    'language' => 'php',
    'language_label' => 'PHP',
    'framework' => 'wordpress',
    'framework_label' => 'WordPress',
    'version' => '6.7.1',
    'runtime_version' => null,
    'node_version' => null,
    'default_port' => 80,
    'color' => '#21759b',
    'evidence' => ['wp-config.php'],
];

beforeEach(function () {
    $this->travelTo('2026-12-05 10:00:00');
});

/**
 * A Laravel folder whose files were last written $minutesAgo minutes ago,
 * registered with the stack WORDPRESS_STACK detected 30 minutes ago: while
 * Dockyard does not detect it again, it says WordPress.
 */
function laravelFolderRememberedAsWordpress(int $minutesAgo = 60): Project
{
    $path = test()->projectFolder('shop', [
        'composer.json' => '{"require":{"laravel/framework":"^13.0"}}',
        'composer.lock' => '{"packages":[{"name":"laravel/framework","version":"v13.2.0"}]}',
    ]);

    foreach (['composer.json', 'composer.lock', ''] as $file) {
        touch(rtrim("{$path}/{$file}", '/'), now()->subMinutes($minutesAgo)->getTimestamp());
    }

    return Project::factory()->create([
        'slug' => 'shop',
        'name' => 'Shop',
        'path' => $path,
        'stack' => WORDPRESS_STACK,
        'stack_detected_at' => now()->subMinutes(30),
    ]);
}

test('registering a project remembers the stack of its folder', function () {
    $this->fakeDocker();
    $path = $this->projectFolder('shop', [
        'compose.yaml' => $this->routableCompose(),
        'composer.json' => '{"require":{"laravel/framework":"^13.0"}}',
    ]);

    app(Dockyard::class)->link($path);

    $project = Project::findBySlugOrFail('shop');
    expect($project->stack)->toMatchArray(['language' => 'php', 'framework' => 'laravel', 'version' => '13.0'])
        ->and($project->stack_detected_at?->toDateTimeString())->toBe('2026-12-05 10:00:00');
});

test('the stack is read from the database while the manifests do not change', function () {
    $project = laravelFolderRememberedAsWordpress();

    $stack = app(Dockyard::class)->stack($project);

    expect($stack->toArray())->toBe(WORDPRESS_STACK);
});

test('a project whose folder is gone keeps the stack it had', function () {
    $project = Project::factory()->create(['stack' => WORDPRESS_STACK, 'stack_detected_at' => now()->subMinutes(30)]);

    expect(app(Dockyard::class)->stack($project)->framework)->toBe('wordpress');
});

test('the stack is detected again and kept when a manifest changes', function (Closure $change) {
    $project = laravelFolderRememberedAsWordpress();

    $change($project->path);
    $stack = app(Dockyard::class)->stack($project);

    expect($stack->framework)->toBe('laravel');
    expect($project->fresh()->stack)->toBe($stack->toArray())
        ->and($project->fresh()->stack_detected_at?->toDateTimeString())->toBe('2026-12-05 10:00:00');
})->with([
    'edited' => function (string $path) {
        touch("{$path}/composer.lock", now()->subMinutes(5)->getTimestamp());
    },
    'edited the second it was detected' => function (string $path) {
        touch("{$path}/composer.lock", now()->subMinutes(30)->getTimestamp());
    },
    'added' => function (string $path) {
        touch("{$path}/.nvmrc", now()->subMinutes(5)->getTimestamp());
    },
    'removed, which changes the folder' => function (string $path) {
        unlink("{$path}/composer.lock");
        touch($path, now()->subMinutes(5)->getTimestamp());
    },
]);

test('a manifest dated in the future counts only once its time comes', function () {
    $project = laravelFolderRememberedAsWordpress();
    touch("{$project->path}/composer.lock", now()->addHour()->getTimestamp());

    $before = app(Dockyard::class)->stack($project)->framework;
    $this->travel(2)->hours();
    $after = app(Dockyard::class)->stack($project)->framework;

    expect($before)->toBe('wordpress')
        ->and($after)->toBe('laravel');
});

test('detecting the stack again saves nothing else that changed in the project', function () {
    $project = laravelFolderRememberedAsWordpress(minutesAgo: 5);
    $project->name = 'Not saved';

    app(Dockyard::class)->stack($project);

    expect($project->fresh()->name)->toBe('Shop')
        ->and($project->fresh()->stack['framework'])->toBe('laravel')
        ->and($project->isDirty('name'))->toBeTrue();
});
