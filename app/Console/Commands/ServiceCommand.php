<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsPortOption;
use App\Console\Summary;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\ServiceChoice;
use App\Models\Project;

/**
 * Shows and changes how Dockyard routes each service of a project, without
 * touching its compose file: `list`, `set` (what the user chooses wins
 * over the `dockyard.*` labels and the detection) and `reset` (the compose
 * file decides again). `start`, `stop` and `restart` act on the containers
 * of one service.
 *
 * @phpstan-import-type ServiceRow from ServiceChoice
 */
class ServiceCommand extends DockyardCommand
{
    use ReadsPortOption;

    protected $signature = 'dockyard:service
        {action=list : list, start, stop, restart, set or reset}
        {service? : Compose service to start, stop, restart or change}
        {--web : Point the project\'s domain at this service}
        {--host= : Extra subdomain of the service (<host>.<project>.localhost); empty for none}
        {--port= : Container port the router reaches}
        {--vite : The service runs a Vite dev server}
        {--no-vite : The service does not run a Vite dev server}
        {--publish=* : Publish a host port of the service on another one (<port>:<new port>; the same port undoes it)}
        {--unpublish=* : Stop publishing a host port of the service}
        {--json : Print JSON (list)}';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Start, stop or restart one service of a project, or change how Dockyard routes it';

    public function handle(Dockyard $dockyard): int
    {
        return $this->dispatchAction([
            'list|ls' => ['Services listed', fn () => $this->list($dockyard)],
            'start' => ['Service started', fn () => $this->start($dockyard)],
            'stop' => ['Service stopped', fn () => $this->stop($dockyard)],
            'restart' => ['Service restarted', fn () => $this->restart($dockyard)],
            'set' => ['Service configured', fn () => $this->set($dockyard)],
            'reset' => ['Service reset', fn () => $this->reset($dockyard)],
        ]);
    }

    private function list(Dockyard $dockyard): void
    {
        $project = $this->project();
        $rows = $dockyard->services($project);
        $stoppedByUser = $dockyard->status($project)->stoppedByUser;

        if ($this->wantsJson()) {
            $this->json(array_map(fn (array $row) => [
                ...$row,
                'source' => $row['source']->value,
                'stopped_by_you' => in_array($row['name'], $stoppedByUser, true),
            ], $rows));

            return;
        }

        $this->table(['Service', 'Address', 'Port', 'Vite', 'Source'], array_map(fn (array $row) => [
            $row['name'],
            $this->address($project, $row),
            $row['port'] ?? '—',
            $row['is_vite'] ? 'yes' : '',
            $row['source']->value,
        ], $rows));

        foreach ($stoppedByUser as $service) {
            $this->components->twoColumnDetail($service, 'stopped by you');
        }

        $hostPorts = $dockyard->hostPorts($project);

        foreach ($hostPorts['choices'] as $choice) {
            $this->components->twoColumnDetail("{$choice['service']}: host port {$choice['port']}", $choice['to'] === null ? 'not published' : "published on {$choice['to']}");
        }

        foreach ($hostPorts['clashes'] as $clash) {
            $others = implode(', ', array_column($clash['others'], 'name'));
            $this->components->warn("{$clash['service']} publishes the port {$clash['published']}, like {$others}. Free one: dockyard service set {$clash['service']} --publish={$clash['port']}:{$clash['suggestion']}");
        }
    }

    private function start(Dockyard $dockyard): Summary
    {
        $service = $this->service();

        return $this->changeHeld(
            $this->holdProject(...),
            "Starting {$service} of :name",
            fn (Project $project, callable $output) => $dockyard->startService($project->slug, $service, $output),
            fn (Project $project) => new Summary("{$service} of {$project->name} started"),
        );
    }

    private function stop(Dockyard $dockyard): Summary
    {
        $service = $this->service();

        return $this->changeHeld(
            $this->holdProject(...),
            "Stopping {$service} of :name",
            fn (Project $project, callable $output) => $dockyard->stopService($project->slug, $service, $output),
            fn (Project $project) => new Summary("{$service} of {$project->name} stopped"),
        );
    }

    private function restart(Dockyard $dockyard): Summary
    {
        $service = $this->service();

        return $this->changeHeld(
            $this->holdProject(...),
            "Restarting {$service} of :name",
            fn (Project $project, callable $output) => $dockyard->restartService($project->slug, $service, $output),
            fn (Project $project) => new Summary("{$service} of {$project->name} restarted"),
        );
    }

    private function set(Dockyard $dockyard): string
    {
        $service = $this->service();
        $host = $this->option('host');
        $port = $this->portOption();
        $published = $this->publishedPortOptions();
        $routing = $this->option('web') || $host !== null || $port !== null || $this->option('vite') || $this->option('no-vite');

        if (! $routing && $published === []) {
            throw new DockyardException('Nothing to change: give --web, --host, --port, --vite, --no-vite, --publish or --unpublish.');
        }

        $project = $this->holdProject();
        $current = $this->current($dockyard, $project, $service);

        $choice = new ServiceChoice(
            web: $this->option('web') || $current['is_web'],
            host: $host ?? $current['host'],
            port: $port ?? $current['port'],
            vite: $this->option('vite') || ($current['is_vite'] && ! $this->option('no-vite')),
        );

        // Before the ports are saved, so a command that is refused changes nothing.
        if ($routing) {
            $dockyard->assertCanConfigureService($project->slug, $service, $choice);
        }

        $dockyard->choosePublishedPorts($project->slug, $service, $published);

        if ($routing) {
            $dockyard->configureService($project->slug, $service, $choice);
        }

        $this->components->info("Saved the settings of {$service}.");

        return "{$service} configured";
    }

    /**
     * The host ports to move (`--publish=3306:3307`) or stop publishing
     * (`--unpublish=3306`), as [port, new port or null].
     *
     * @return list<array{0: int, 1: ?int}>
     *
     * @throws DockyardException when one is not a port or a pair of ports, all checked before any is used
     */
    private function publishedPortOptions(): array
    {
        $choices = [];

        foreach ((array) $this->option('publish') as $pair) {
            if (! preg_match('/^(\d+):(\d+)\z/', (string) $pair, $match)) {
                throw new DockyardException('Write --publish as <port>:<new port>, e.g. --publish=3306:3307.');
            }

            $choices[] = [$this->portNumber($match[1]), $this->portNumber($match[2])];
        }

        foreach ((array) $this->option('unpublish') as $port) {
            $choices[] = [$this->portNumber((string) $port), null];
        }

        return $choices;
    }

    private function reset(Dockyard $dockyard): string
    {
        $service = $this->service();
        $project = $this->holdProject();
        $dockyard->resetService($project->slug, $service);
        $this->components->info("The compose file decides how {$service} is routed again.");

        return "{$service} reset";
    }

    private function service(): string
    {
        return (string) ($this->argument('service') ?? throw new DockyardException('Name the service: `dockyard service :action <service>`.', ['action' => (string) $this->argument('action')]));
    }

    /**
     * @return ServiceRow
     *
     * @throws DockyardException when the project has no such service
     */
    private function current(Dockyard $dockyard, Project $project, string $service): array
    {
        foreach ($dockyard->services($project) as $row) {
            if ($row['name'] === $service && $row['in_compose']) {
                return $row;
            }
        }

        throw new DockyardException('The compose file has no service named [:service].', ['service' => $service]);
    }

    /**
     * Where the service answers: the project's domain, its subdomain, or
     * nothing; a service the compose file no longer has says so.
     *
     * @param  ServiceRow  $row
     */
    private function address(Project $project, array $row): string
    {
        return match (true) {
            ! $row['in_compose'] => 'not in the compose file',
            $row['is_web'] => $project->domain(),
            $row['host'] !== null => "{$row['host']}.{$project->domain()}",
            default => '—',
        };
    }
}
