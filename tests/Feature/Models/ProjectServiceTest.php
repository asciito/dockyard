<?php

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
