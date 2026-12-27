<?php

namespace App\Dockyard\Docker;

use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Compose\NodeServices;
use App\Dockyard\Exceptions\DockyardException;

/**
 * What Docker runs: the listings of containers and volumes, how their
 * output is read, and whether Docker answers with its containers by
 * Compose project, kept until forget().
 *
 * In the app's windows that status comes from what the supervisor
 * publishes (SharedDockerStatus), so a render runs no process. While that
 * status is stale, Docker is asked once and the answer kept.
 *
 * @phpstan-import-type Container from Docker
 */
class ContainerListing
{
    /**
     * `docker` arguments that list every container Compose manages, one JSON
     * object per line. Each field, the two Compose labels included, goes
     * through `json`, so no value (a label with commas, quotes or newlines)
     * can change another field: the `Labels` column joins every label with
     * commas and cannot tell them apart.
     */
    public const LIST_CONTAINERS = [
        'ps', '-a', '--filter', 'label=com.docker.compose.project', '--format',
        '{"ID":{{json .ID}},"Names":{{json .Names}},"State":{{json .State}},"Status":{{json .Status}},"Image":{{json .Image}},"Ports":{{json .Ports}},'
        .'"ComposeProject":{{json (.Label "com.docker.compose.project")}},"ComposeService":{{json (.Label "com.docker.compose.service")}},'
        .'"OneOff":{{json (.Label "com.docker.compose.oneoff")}}}',
    ];

    /**
     * `docker` arguments that list every volume, one JSON object per line,
     * with the two labels Dockyard reads. Each field goes through `json`, so
     * no value (a label with commas, quotes or newlines) can change another
     * field: the `Labels` column joins every label with commas and cannot
     * tell them apart.
     */
    public const LIST_VOLUMES = [
        'volume', 'ls', '--format',
        '{"Name":{{json .Name}},"ComposeProject":{{json (.Label "com.docker.compose.project")}},"Generated":{{json (.Label "'.ComposeOverride::GENERATED_VOLUME.'")}}}',
    ];

    /**
     * Whether Docker answers and its containers by Compose project, until
     * forget().
     *
     * @var array{available: bool, containers: array<string, list<Container>>}|null
     */
    private ?array $status = null;

    /**
     * @param  SharedDockerStatus|null  $shared  the status the supervisor publishes, for the windows only
     */
    public function __construct(
        private readonly DockerProcess $process,
        private readonly ?SharedDockerStatus $shared = null,
    ) {}

    /**
     * Whether the status comes from what the supervisor publishes: true in
     * the app's windows.
     */
    public function readsPublishedStatus(): bool
    {
        return $this->shared !== null;
    }

    /**
     * Whether Docker answers and what it runs, worked out once until
     * forget(): in the windows, from the status the supervisor publishes
     * while it is current; otherwise from a listing.
     *
     * @return array{available: bool, containers: array<string, list<Container>>}
     */
    public function status(): array
    {
        return $this->status ??= $this->shared?->current() ?? $this->listStatus();
    }

    /**
     * Ask Docker again what runs, in the windows too, and keep the answer.
     *
     * @return array<string, list<Container>>
     */
    public function fresh(): array
    {
        $this->status = $this->listStatus();

        return $this->status['containers'];
    }

    /**
     * Ask Docker again what runs, and keep the answer; a Docker that does
     * not answer throws, and leaves no status kept.
     *
     * @return array<string, list<Container>>
     *
     * @throws DockyardException when Docker does not answer
     */
    public function freshOrFail(): array
    {
        $this->forget();
        $containers = $this->list();
        $this->status = ['available' => true, 'containers' => $containers];

        return $containers;
    }

    /**
     * Make the next status() work out the status again.
     */
    public function forget(): void
    {
        $this->status = null;
    }

    /**
     * Ask Docker what runs. A Docker that does not answer runs nothing.
     *
     * @return array{available: bool, containers: array<string, list<Container>>}
     */
    private function listStatus(): array
    {
        try {
            return ['available' => true, 'containers' => $this->list()];
        } catch (DockyardException) {
            return ['available' => false, 'containers' => []];
        }
    }

    /**
     * @return array<string, list<Container>>
     *
     * @throws DockyardException when Docker does not answer
     */
    private function list(): array
    {
        return self::containers($this->process->queryOrFail(self::LIST_CONTAINERS, 15)->output());
    }

    /**
     * The containers in the output of a container listing, grouped by
     * Compose project. A line that is not JSON, or lacks the id or the
     * Compose project, is left out, and so is a one-off container (`compose
     * run`, such as a project's tool) or the one that prepares the
     * `node_modules` volume and ends (NodeServices::OWNER) unless
     * $withOneOff: it is not part of what the project runs, so it does not
     * change its state, but going down removes it. The same goes for a
     * container about to replace another (withoutReplacements()).
     *
     * @return array<string, list<Container>>
     */
    public static function containers(string $output, bool $withOneOff = false): array
    {
        $composeProjects = [];

        foreach (array_filter(explode("\n", $output)) as $line) {
            $row = json_decode($line, true);

            if (! is_array($row) || ! is_string($row['ID'] ?? null) || $row['ID'] === ''
                || ! is_string($row['ComposeProject'] ?? null) || $row['ComposeProject'] === '') {
                continue;
            }

            $isOneOff = strtolower((string) ($row['OneOff'] ?? '')) === 'true' || ($row['ComposeService'] ?? null) === NodeServices::OWNER;

            if (! $withOneOff && $isOneOff) {
                continue;
            }

            $composeProject = $row['ComposeProject'];
            $service = $row['ComposeService'] ?? null;

            $composeProjects[$composeProject][] = [
                'id' => $row['ID'],
                'name' => (string) ($row['Names'] ?? ''),
                'service' => is_string($service) && $service !== '' ? $service : null,
                'state' => strtolower((string) ($row['State'] ?? 'unknown')),
                'status' => HumanStatus::of((string) ($row['Status'] ?? '')),
                'image' => (string) ($row['Image'] ?? ''),
                'ports' => (string) ($row['Ports'] ?? ''),
            ];
        }

        return $withOneOff ? $composeProjects : array_map(self::withoutReplacements(...), $composeProjects);
    }

    /**
     * $containers without those that wait for the one they replace to stop.
     * To recreate a container, Compose first creates the new one, named
     * after the old one's id (`<id>_shop-web-1`), and gives it its name once
     * the old one is gone: until then, both belong to the same service.
     *
     * @param  list<Container>  $containers
     * @return list<Container>
     */
    private static function withoutReplacements(array $containers): array
    {
        $ids = array_column($containers, 'id');

        return array_values(array_filter($containers, fn (array $container) => ! in_array(strstr($container['name'], '_', true), $ids, true)));
    }

    /**
     * The ids of the containers of each of $composeProjects in the output
     * of a container listing, one-off ones included: going down removes them.
     *
     * @param  list<string>  $composeProjects
     * @return array<string, list<string>>
     */
    public static function containerIds(string $output, array $composeProjects): array
    {
        $containers = self::containers($output, withOneOff: true);
        $ids = [];

        foreach ($composeProjects as $composeProject) {
            $ids[$composeProject] = array_column($containers[$composeProject] ?? [], 'id');
        }

        return $ids;
    }

    /**
     * The volumes in the output of a volume listing, with the labels
     * Dockyard reads: `com.docker.compose.project` and
     * ComposeOverride::GENERATED_VOLUME. A label the volume does not have is
     * left out; a line that is not JSON, or lacks the name, too.
     *
     * @return array<string, array<string, string>> the labels of each volume, by its name
     */
    public static function volumes(string $output): array
    {
        $volumes = [];

        foreach (array_filter(explode("\n", $output)) as $line) {
            $row = json_decode($line, true);

            if (! is_array($row) || ! is_string($row['Name'] ?? null) || $row['Name'] === '') {
                continue;
            }

            $labels = [];

            foreach (['ComposeProject' => 'com.docker.compose.project', 'Generated' => ComposeOverride::GENERATED_VOLUME] as $field => $label) {
                if (is_string($row[$field] ?? null) && $row[$field] !== '') {
                    $labels[$label] = $row[$field];
                }
            }

            $volumes[$row['Name']] = $labels;
        }

        return $volumes;
    }
}
