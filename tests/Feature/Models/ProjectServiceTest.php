<?php

use App\Dockyard\Support\ServiceSource;
use App\Models\Project;
use App\Models\ProjectService;
use Illuminate\Database\UniqueConstraintViolationException;

test('a project cannot have two services with the same name', function () {
    $project = Project::factory()->create();
    ProjectService::factory()->for($project)->create(['name' => 'web']);

    expect(fn () => ProjectService::factory()->for($project)->create(['name' => 'web']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('services of different projects can share a name', function () {
    ProjectService::factory()->create(['name' => 'web']);
    ProjectService::factory()->create(['name' => 'web']);

    expect(ProjectService::query()->where('name', 'web')->count())->toBe(2);
});

test('a project has one web service at most', function () {
    $project = Project::factory()->create();
    ProjectService::factory()->for($project)->web()->create();

    expect(fn () => ProjectService::factory()->for($project)->web()->create())
        ->toThrow(UniqueConstraintViolationException::class);
});

test('a project can have many services besides its web one', function () {
    $project = Project::factory()->create();
    ProjectService::factory()->for($project)->web()->create();

    ProjectService::factory()->for($project)->count(2)->create();

    expect($project->services()->count())->toBe(3);
});

test('a service reads back its settings and where they come from', function () {
    $service = ProjectService::factory()->create([
        'port' => 5173,
        'is_vite' => true,
        'published_ports' => [5173],
        'source' => ServiceSource::Label,
    ])->fresh();

    expect($service->port)->toBe(5173)
        ->and($service->is_vite)->toBeTrue()
        ->and($service->is_web)->toBeFalse()
        ->and($service->published_ports)->toBe([5173])
        ->and($service->source)->toBe(ServiceSource::Label);
});
