<?php

namespace Database\Factories;

use App\Dockyard\Support\ComposeSource;
use App\Models\Project;
use App\Models\ProjectService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Projects with their own compose file, in folders that do not exist: a
 * test that needs the folder creates it with projectFolder().
 *
 * @extends Factory<Project>
 */
final class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $slug = 'project-'.Str::lower(Str::random(8));

        return [
            'slug' => $slug,
            'name' => $slug,
            'path' => "/projects/{$slug}",
            'compose_source' => ComposeSource::Project,
            'https' => true,
        ];
    }

    /**
     * With the compose file Dockyard generated instead of the project's own.
     */
    public function generated(): static
    {
        return $this->state(['compose_source' => ComposeSource::Generated]);
    }

    /**
     * With its domain pointing at $service on $port. A project that is only
     * made gets the service as its loaded relation.
     */
    public function withWebService(string $service = 'web', int $port = 80): static
    {
        $attributes = ['name' => $service, 'port' => $port];

        return $this
            ->afterMaking(fn (Project $project) => $project->setRelation('webService', ProjectService::factory()->web()->make([...$attributes, 'project_id' => $project->getKey()])))
            ->afterCreating(fn (Project $project) => $project->setRelation('webService', ProjectService::factory()->web()->for($project)->create($attributes)));
    }
}
