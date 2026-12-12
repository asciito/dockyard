<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Addons\Addons;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Compose\PortMapping;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Settings;
use App\Dockyard\Support\Message;
use App\Models\Project;

/**
 * The ports of this Mac that projects and add-ons publish. Two of them
 * cannot publish the same one at once: Docker refuses to start the second.
 * Dockyard finds the clashes between registered projects and add-ons, and
 * the user settles each one by service, moving the port or not publishing
 * it (ProjectServices::choosePort()), which the override applies.
 *
 * @phpstan-type Clash array{service: string, port: int, published: int, others: list<array{name: string, compose_project: string}>, suggestion: int}
 * @phpstan-type Choice array{service: string, port: int, to: ?int}
 */
final class HostPorts
{
    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly Addons $addons,
        private readonly Docker $docker,
        private readonly Host $host,
        private readonly Settings $settings,
    ) {}

    /**
     * Each host port of $project that another registered project or an
     * add-on publishes too, with who and the first free port after it.
     * $report is the project's, from ProjectCompose::inspect(), so it
     * knows the user's choices.
     *
     * @return list<Clash>
     */
    public function clashes(Project $project, ComposeReport $report): array
    {
        $report->assertConfigured();
        $others = $this->othersPorts($project);
        $own = $report->hostPorts($this->settings->routerPorts());
        $used = [...array_keys($others), ...array_column($own, 'published')];
        $clashes = [];

        foreach ($own as $entry) {
            $owners = $others[$entry['published']] ?? [];

            if ($owners === []) {
                continue;
            }

            $clashes[] = [...$entry, 'others' => $owners, 'suggestion' => $this->freePort($entry['published'], $used)];
        }

        return $clashes;
    }

    /**
     * The host ports the user moved or stopped publishing, from $report.
     *
     * @return list<Choice>
     */
    public function choices(ComposeReport $report): array
    {
        $report->assertConfigured();
        $choices = [];

        foreach ($report->publishedPorts as $service => $ports) {
            foreach ($ports as $port => $to) {
                $choices[] = ['service' => (string) $service, 'port' => (int) $port, 'to' => $to];
            }
        }

        return $choices;
    }

    /**
     * Refuse to start $project while a project or add-on that is running
     * publishes one of its host ports: Docker would fail halfway.
     *
     * @throws DockyardException
     */
    public function assertNoRunningClash(Project $project, ComposeReport $report): void
    {
        $running = $this->docker->runningComposeProjects();

        foreach ($this->clashes($project, $report) as $clash) {
            foreach ($clash['others'] as $other) {
                if (in_array($other['compose_project'], $running, true)) {
                    throw new DockyardException(new Message(':other, which is running, also publishes the port :port that `:service` publishes. Give `:service` another port in the Services tab, or run `dockyard service set :service --publish=:port::suggestion`.', [
                        'other' => $other['name'],
                        'port' => $clash['published'],
                        'service' => $clash['service'],
                        'suggestion' => $clash['suggestion'],
                    ]));
                }
            }
        }
    }

    /**
     * The host ports every other project and every add-on publish, with
     * who publishes each one.
     *
     * @return array<int, list<array{name: string, compose_project: string}>>
     */
    private function othersPorts(Project $project): array
    {
        $ports = [];
        $reserved = $this->settings->routerPorts();

        foreach (Project::all() as $other) {
            if ($other->is($project)) {
                continue;
            }

            foreach ($this->compose->inspect($other)->hostPorts($reserved) as $entry) {
                $ports[$entry['published']][] = ['name' => "{$other->name} ({$entry['service']})", 'compose_project' => $other->composeProjectName()];
            }
        }

        foreach ($this->addons->all() as $addon) {
            foreach ($addon->ports as $port) {
                $ports[(int) $port][] = ['name' => $addon->name, 'compose_project' => $addon->composeProjectName()];
            }
        }

        return $ports;
    }

    /**
     * The first port after $port that no project or add-on publishes,
     * the router does not use and nothing on this Mac listens on, or the
     * nearest one before it when every port after it up to
     * PortMapping::LAST_PORT is taken.
     *
     * @param  list<int>  $used
     *
     * @throws DockyardException when every port is taken
     */
    private function freePort(int $port, array $used): int
    {
        $taken = [...$used, ...$this->settings->routerPorts()];

        for ($candidate = $port + 1; $candidate <= PortMapping::LAST_PORT; $candidate++) {
            if ($this->isFree($candidate, $taken)) {
                return $candidate;
            }
        }

        for ($candidate = $port - 1; $candidate >= 1; $candidate--) {
            if ($this->isFree($candidate, $taken)) {
                return $candidate;
            }
        }

        throw self::noFreePort(1);
    }

    /**
     * The error for a suggestion that found every port from $from up to
     * PortMapping::LAST_PORT taken.
     */
    public static function noFreePort(int $from): DockyardException
    {
        return new DockyardException('Every port from :port to :last is taken, so Dockyard cannot suggest one. Choose another port.', ['port' => $from, 'last' => PortMapping::LAST_PORT]);
    }

    /**
     * Whether $port is not in $taken and nothing on this Mac listens on it.
     *
     * @param  list<int>  $taken
     */
    private function isFree(int $port, array $taken): bool
    {
        return ! in_array($port, $taken, true) && ! $this->host->portInUse($port);
    }
}
