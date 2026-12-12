<?php

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\ComposeSource;
use App\Dockyard\Support\ServiceSource;
use App\Models\Project;
use App\Models\ProjectService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The registry holds one project per slug and per folder, and the database
 * refuses the second one even when two processes register it at the same
 * time.
 */

test('two projects cannot share a slug', function () {
    Project::factory()->create(['slug' => 'shop']);

    expect(fn () => Project::factory()->create(['slug' => 'shop']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('two projects cannot share a folder', function () {
    Project::factory()->create(['path' => '/projects/shop']);

    expect(fn () => Project::factory()->create(['path' => '/projects/shop']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('a project reads back its compose source, HTTPS and detected stack', function () {
    $stack = ['language' => 'php', 'framework' => 'laravel', 'version' => '13.0'];

    $project = Project::factory()->generated()->create([
        'https' => false,
        'stack' => $stack,
        'stack_detected_at' => '2026-12-05 10:30:00',
    ])->fresh();

    expect($project->compose_source)->toBe(ComposeSource::Generated)
        ->and($project->https)->toBeFalse()
        ->and($project->stack)->toBe($stack)
        ->and($project->stack_detected_at?->toDateTimeString())->toBe('2026-12-05 10:30:00');
});

test('removing a project removes its services', function () {
    $service = ProjectService::factory()->create();

    $service->project->delete();

    expect($service->fresh())->toBeNull();
});

test('a project is never saved with a slug that is not a valid name or that dockyard keeps', function (string $slug) {
    expect(fn () => Project::factory()->create(['slug' => $slug]))
        ->toThrow(InvalidArgumentException::class, "[{$slug}] is not a valid project slug.");

    expect(Project::query()->count())->toBe(0);
})->with([
    'reserved name' => 'dockyard',
    'reserved prefix' => 'dockyard-router',
]);

test('an unknown project fails with its slug', function () {
    expect(fn () => Project::findBySlugOrFail('shop'))
        ->toThrow(DockyardException::class, 'Project [shop] is not registered.');
});

test('projects are listed by name whatever its case and keyed by slug', function () {
    Project::factory()->create(['slug' => 'web', 'name' => 'web']);
    Project::factory()->create(['slug' => 'api', 'name' => 'API']);
    Project::factory()->create(['slug' => 'blog', 'name' => 'Blog']);

    expect(Project::allByName()->keys()->all())->toBe(['api', 'blog', 'web']);
});

test('pointing the domain at another service keeps the old one as a plain service', function () {
    $project = Project::factory()->withWebService('web', 80)->create();

    $project->pointDomainAt('app', 8080, ServiceSource::User);

    $services = $project->services()->orderBy('name')->get();
    expect($services->pluck('name')->all())->toBe(['app', 'web'])
        ->and($services->pluck('is_web')->all())->toBe([true, false])
        ->and($project->fresh()->webService->only('name', 'port', 'source'))->toBe(['name' => 'app', 'port' => 8080, 'source' => ServiceSource::User]);
});

test('pointing the domain at the same service changes its port and who chose it', function () {
    $project = Project::factory()->withWebService('web', 80)->create();

    $project->pointDomainAt('web', 8080, ServiceSource::User);

    expect($project->services()->count())->toBe(1)
        ->and($project->fresh()->webService->only('port', 'source'))->toBe(['port' => 8080, 'source' => ServiceSource::User]);
});

test('updating dockyard drops the compose file kept for each project and keeps the rest of the registry', function () {
    $migration = require base_path('database/migrations/dockyard/2026_12_11_120000_drop_compose_file_from_projects.php');
    $migration->down();
    $project = Project::factory()->withWebService('web', 8080)->create(['slug' => 'shop', 'path' => '/projects/shop']);
    DB::connection('dockyard')->table('projects')->update(['compose_file' => '/projects/shop/compose.yaml']);

    $migration->up();

    expect(Schema::connection('dockyard')->hasColumn('projects', 'compose_file'))->toBeFalse()
        ->and($project->fresh()->slug)->toBe('shop')
        ->and($project->fresh()->webService->port)->toBe(8080)
        ->and(fn () => Project::factory()->create(['slug' => 'shop']))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => Project::factory()->create(['path' => '/projects/shop']))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => ProjectService::factory()->for($project)->web()->create())->toThrow(UniqueConstraintViolationException::class);
});
