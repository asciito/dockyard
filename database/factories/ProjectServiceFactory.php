<?php

namespace Database\Factories;

use App\Dockyard\Support\ServiceSource;
use App\Models\Project;
use App\Models\ProjectService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A detected service that is not the web one, in a project of its own
 * unless the test gives one with for().
 *
 * @extends Factory<ProjectService>
 */
final class ProjectServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => 'service-'.Str::lower(Str::random(6)),
            'source' => ServiceSource::Detected,
        ];
    }

    /**
     * A service whose settings the user chose in the app.
     */
    public function fromUser(): static
    {
        return $this->state(['source' => ServiceSource::User]);
    }

    /**
     * The service the project's domain points at.
     */
    public function web(): static
    {
        return $this->state(['is_web' => true, 'port' => 80]);
    }
}
