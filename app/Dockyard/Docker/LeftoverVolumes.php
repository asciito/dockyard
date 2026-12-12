<?php

namespace App\Dockyard\Docker;

use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Exceptions\DockyardException;
use App\Models\Addon;
use App\Models\Project;

/**
 * The Docker volumes Dockyard created that no longer have an owner: the data
 * of an add-on removed without --purge, and the named volumes of a project
 * with a generated compose file removed without stopping it. Only volumes
 * Dockyard can tell are its own are listed, so the user's other volumes are
 * never offered for deletion:
 *
 *   - an add-on's belong to the Compose project `dockyard-addon-<key>`;
 *   - a generated project's carry the label ComposeOverride::GENERATED_VOLUME
 *     and belong to its Compose project.
 *
 * @phpstan-type LeftoverVolume array{name: string, kind: 'addon'|'project', owner: string}
 */
final class LeftoverVolumes
{
    private const COMPOSE_PROJECT = 'com.docker.compose.project';

    private const ADDON_PREFIX = 'dockyard-addon-';

    public function __construct(private readonly Docker $docker) {}

    /**
     * The leftover volumes, by name. `owner` is the add-on's key or the
     * Compose project of the project that is gone.
     *
     * @return list<LeftoverVolume>
     *
     * @throws DockyardException when Docker does not answer
     */
    public function find(): array
    {
        $addonKeys = Addon::query()->pluck('key')->all();
        $composeProjects = Project::all()->map(fn (Project $project) => $project->composeProjectName())->all();
        $leftovers = [];

        foreach ($this->docker->volumesWithLabels() as $name => $labels) {
            $composeProject = $labels[self::COMPOSE_PROJECT] ?? '';

            if (str_starts_with($composeProject, self::ADDON_PREFIX)) {
                $key = substr($composeProject, strlen(self::ADDON_PREFIX));

                if (! in_array($key, $addonKeys, true)) {
                    $leftovers[] = ['name' => $name, 'kind' => 'addon', 'owner' => $key];
                }

                continue;
            }

            $generated = ($labels[ComposeOverride::GENERATED_VOLUME] ?? null) === 'true';

            if ($generated && $composeProject !== '' && ! in_array($composeProject, $composeProjects, true)) {
                $leftovers[] = ['name' => $name, 'kind' => 'project', 'owner' => $composeProject];
            }
        }

        usort($leftovers, fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $leftovers;
    }

    /**
     * Delete the volumes $names, with their data. Each must be a leftover
     * volume: a volume Dockyard does not list is refused before anything is
     * deleted. A volume a container still uses cannot be deleted: Docker
     * says so and the rest go on.
     *
     * @param  list<string>  $names
     *
     * @throws DockyardException when a name is not a leftover volume, or some could not be deleted
     */
    public function remove(array $names, ?callable $output = null): void
    {
        $leftovers = array_column($this->find(), 'name');
        $unknown = array_values(array_diff($names, $leftovers));

        if ($unknown !== []) {
            throw new DockyardException('These are not volumes left over by Dockyard: :volumes.', ['volumes' => implode(', ', $unknown)]);
        }

        $failed = [];

        foreach ($names as $name) {
            $result = $this->docker->run(['volume', 'rm', $name], timeout: 60, output: $output);

            if ($result->failed()) {
                $failed[] = $name;
            }
        }

        if ($failed !== []) {
            throw new DockyardException('Could not delete :volumes. A container may still use them: stop it and try again.', ['volumes' => implode(', ', $failed)]);
        }
    }
}
