<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Addons\Addons;
use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Certificates\LocalCa;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Compose\CustomOverride;
use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Docker\ComposeLogs;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\InvalidComposeException;
use App\Dockyard\Host\Host;
use App\Dockyard\Router\Router;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Sharing\ProjectSharing;
use App\Dockyard\Support\ContainerStatus;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\ProgressWriter;
use App\Dockyard\Support\Warnings;
use App\Models\Project;
use App\Models\ProjectService;
use PDOException;

/**
 * Starts and stops the containers of registered projects with Docker
 * Compose, all of a project or one service of it, and brings everything
 * down when the app quits.
 */
final class ProjectRunner
{
    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly ProjectPublisher $publisher,
        private readonly ViteServers $vite,
        private readonly LocalCa $ca,
        private readonly CustomOverride $custom,
        private readonly Certificates $certificates,
        private readonly Router $router,
        private readonly Docker $docker,
        private readonly Addons $addons,
        private readonly Paths $paths,
        private readonly Host $host,
        private readonly Warnings $warnings,
        private readonly Runtimes $runtimes,
        private readonly HostPorts $hostPorts,
        private readonly ProjectServices $services,
        private readonly ProjectSharing $sharing,
    ) {}

    /**
     * Start the project's containers. It reads the compose files again
     * rather than trusting the kept reading, whose fingerprint misses
     * included, extended and env files. It first refuses when Docker does not
     * answer, when the project's folder no longer exists (it was moved or
     * deleted) or Docker cannot see it (it would start with the
     * folder empty), a compose file or a custom override that is not
     * valid, and a host port that a running project or add-on publishes
     * too (HostPorts). Then it starts the router if it is down,
     * issues the certificate when HTTPS has none that covers the domain, and
     * writes the site and the override again. A certificate issued while
     * the project runs also recreates its Vite servers, which `up -d` would
     * leave serving the old one. A Vite port that another server on this
     * Mac takes on [::1] is a warning. After issuing a certificate, the last
     * step asks macOS to trust the local CA: a refusal is a warning and the
     * project still runs. The services the user stopped by hand start too.
     *
     * @throws DockyardException
     */
    public function start(string $slug, ?callable $output = null): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $report = $this->assertCanStart($project);

        $this->up($project, $report, ['--remove-orphans'], [], $output);
        $this->services->forgetEveryStopped($project);

        return $project;
    }

    /**
     * start() when no one asked for this project now: Dockyard opened, or
     * its machine started again. The services the user stopped by hand stay
     * stopped, unless that is all of them: then nothing would run, so they
     * all start.
     *
     * `--scale` leaves them out, rather than naming the others, so a service
     * that only the user's custom override defines starts too, and Compose
     * does not wait for one that others depend on.
     *
     * @throws DockyardException
     */
    public function resume(string $slug, ?callable $output = null): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $report = $this->assertCanStart($project);

        $marked = $this->stoppedByUser($project);
        $running = $marked === [] ? [] : $this->docker->runningServices($project->composeProjectName());
        $leftOut = array_values(array_intersect($report->serviceNames(), array_diff($marked, $running)));

        if ($leftOut === $report->serviceNames()) {
            $leftOut = [];
        }

        $options = ['--remove-orphans'];

        foreach ($leftOut as $service) {
            ProgressWriter::to($output)->line("Leaving {$service} stopped, as you left it.");
            array_push($options, '--scale', "{$service}=0");
        }

        $this->up($project, $report, $options, [], $output);
        $this->services->forgetStopped($project, array_values(array_diff($marked, $leftOut)));

        return $project;
    }

    /**
     * Start one service of the project, as start() does it, with the ones it
     * depends on: Compose starts those too, so none of them counts as
     * stopped by hand any more.
     *
     * @throws DockyardException when the project has no such service or it cannot start
     */
    public function startService(string $slug, string $service, ?callable $output = null): Project
    {
        return $this->upService($slug, $service, [], $output);
    }

    /**
     * Like startService(), but the container of the service is created again
     * even while it runs, so changes to the compose files take effect.
     *
     * @throws DockyardException when the project has no such service or it cannot start
     */
    public function restartService(string $slug, string $service, ?callable $output = null): Project
    {
        return $this->upService($slug, $service, ['--force-recreate'], $output);
    }

    /**
     * Stop one service of the project, leaving its container and whatever
     * depends on it, and remember that the user stopped it. Like takeDown(),
     * it goes by the Compose project name alone, so a broken compose file or
     * a folder that was moved never prevents it.
     *
     * @throws DockyardException when the service has no container or Docker cannot stop it
     */
    public function stopService(string $slug, string $service, ?callable $output = null): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $this->docker->ensureAvailable();

        if (! in_array($service, $this->docker->servicesWithContainers($project->composeProjectName()), true)) {
            throw new DockyardException(':name has no container of a service named [:service].', ['name' => $project->name, 'service' => $service]);
        }

        ProgressWriter::to($output)->line("docker compose stop {$service}");
        $result = $this->docker->compose($project->composeProjectName(), null, ['stop', $service], output: $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed(':name could not be stopped', $result->errorOutput(), ['name' => $service]);
        }

        $this->docker->forgetCache();
        $this->services->markStopped($project, $service);

        return $project;
    }

    /**
     * @param  list<string>  $options  extra options for `docker compose up`
     *
     * @throws DockyardException
     */
    private function upService(string $slug, string $service, array $options, ?callable $output): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $report = $this->assertCanStart($project);

        // A service that only the custom override defines is not in the report.
        if (! in_array($service, $report->serviceNames(), true)
            && ! in_array($service, $this->docker->servicesWithContainers($project->composeProjectName()), true)) {
            throw new DockyardException('The compose file has no service named [:service].', ['service' => $service]);
        }

        $this->up($project, $report, $options, [$service], $output);
        $this->services->forgetStopped($project, [$service, ...$this->docker->runningServices($project->composeProjectName())]);

        return $project;
    }

    /**
     * Refuse to start the project, before anything changes, for the reasons
     * start() gives, and return what its compose files say, read again.
     *
     * @throws DockyardException
     */
    private function assertCanStart(Project $project): ComposeReport
    {
        $slug = $project->slug;
        $this->docker->ensureAvailable();

        if (! is_dir($project->path)) {
            throw DockyardException::missingFolder($project->path);
        }

        if (! $this->runtimes->sees($project->path)) {
            throw new DockyardException(Runtimes::unsharedFolder($project->path));
        }

        $report = $this->compose->inspect($project, fresh: true);

        if (! $report->isValid()) {
            throw new InvalidComposeException($report);
        }

        $customError = $this->custom->error($slug);

        if ($customError !== null) {
            throw new DockyardException('The custom Compose override of :name (:path) is not valid: :error', ['name' => $project->name, 'path' => $this->paths->customOverride($slug), 'error' => $customError]);
        }

        $this->hostPorts->assertNoRunningClash($project, $report);

        return $report;
    }

    /**
     * Run `docker compose up -d` for $services, or for the whole project when
     * there are none, with what start() does before and after it.
     *
     * @param  list<string>  $options  extra options for `docker compose up`
     * @param  list<string>  $services
     *
     * @throws DockyardException
     */
    private function up(Project $project, ComposeReport $report, array $options, array $services, ?callable $output): void
    {
        $this->router->ensureRunning($output);

        $issued = false;
        $reissuedWhileRunning = false;

        if ($project->https && ! $this->certificates->covers($project)) {
            $reissuedWhileRunning = $this->isRunning($project);

            ProgressWriter::to($output)->line("Issuing a certificate for {$project->domain()}…");
            $this->certificates->issue($project, $output);
            $issued = true;
        }

        $this->publisher->publish($project, $report, certificateIssued: $issued);

        $files = $this->compose->composeFiles($project);
        $fileNames = implode(' + ', array_map(basename(...), $this->compose->projectFiles($project))).' + Dockyard override';

        if (in_array($this->paths->customOverride($project->slug), $files, true)) {
            $fileNames .= ' + custom override';
        }

        ProgressWriter::to($output)->line(implode(' ', ['docker compose up -d', ...$services, "({$fileNames})"]));
        $result = $this->docker->compose($project->composeProjectName(), $files, ['up', '-d', ...$options, ...$services], $project->path, $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed(':name could not be started', $result->errorOutput(), ['name' => $project->name]);
        }

        $this->warnAboutTakenVitePorts($project, $report);

        if ($reissuedWhileRunning) {
            $this->vite->restart($project, $output);
        }

        if ($issued) {
            $this->ca->askToTrust($output);
        }
    }

    /**
     * Stop the project's containers and remove them with their anonymous
     * volumes (takeDown()). Its named volumes stay. A shared project stops
     * being shared first.
     *
     * @throws DockyardException
     */
    public function stop(string $slug, ?callable $output = null): Project
    {
        $project = Project::findBySlugOrFail($slug);

        $this->sharing->stop($slug, $output);
        $this->takeDown($project, 10, output: $output);

        return $project;
    }

    /**
     * Bring $project down (Docker::composeDown()) by its Compose project
     * name alone, without its compose files or its folder: Docker finds its
     * containers by their label, so a broken compose file, a broken custom
     * override or a folder that was moved never prevents it.
     *
     * @param  list<string>  $options  extra options for `docker compose down`
     *
     * @throws DockyardException when Docker cannot stop them
     */
    public function takeDown(Project $project, int $timeout, array $options = [], ?callable $output = null): void
    {
        $result = $this->docker->composeDown($project->composeProjectName(), null, $timeout, $options, output: $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed(':name could not be stopped', $result->errorOutput(), ['name' => $project->name]);
        }
    }

    /**
     * Stop the containers and then start(), so changes to the compose files
     * take effect. A shared project stays shared, at the same address.
     *
     * @throws DockyardException
     */
    public function restart(string $slug, ?callable $output = null): Project
    {
        $this->takeDown(Project::findBySlugOrFail($slug), 10, output: $output);

        return $this->start($slug, $output);
    }

    public function status(Project $project): ContainerStatus
    {
        return $this->docker->statusOf($project->composeProjectName(), $this->stoppedByUser($project));
    }

    /**
     * The services marked as stopped by hand, running or not.
     *
     * @return list<string>
     */
    private function stoppedByUser(Project $project): array
    {
        return array_values($project->servicesStoppedByUser->map(fn (ProjectService $service) => $service->name)->all());
    }

    /**
     * The last $lines lines of every container's log, with timestamps, in
     * time order (ComposeLogs).
     */
    public function logs(Project $project, int $lines = 300): string
    {
        $result = $this->docker->compose($project->composeProjectName(), null, ['logs', '--tail', (string) $lines, '--no-color', '--timestamps'], timeout: 30);

        return ComposeLogs::inTimeOrder(trim($result->output()."\n".$result->errorOutput()));
    }

    /**
     * Stop every registered project and the router. They are brought down
     * in parallel so this fits in the few seconds the app has while quitting.
     * The tunnels of the shared projects end even when Docker does not answer.
     *
     * @return array<string, bool>
     */
    public function teardown(?callable $output = null): array
    {
        foreach ($this->sharing->slugs() as $slug) {
            rescue(fn () => $this->sharing->stop($slug, $output));
        }

        if (! $this->docker->available()) {
            return [];
        }

        try {
            $composeProjects = $this->composeProjectsWithContainers();
        } catch (PDOException $e) {
            // Without the registry there is no telling which compose projects
            // are Dockyard's; the router, at least, is always `dockyard`.
            $composeProjects = [];
            $this->warnings->add(new Message('Dockyard could not read its database, so its projects and add-ons were left running: :problem.', ['problem' => DockyardDatabase::reason($e)]));
        }

        $progress = ProgressWriter::to($output);
        $count = count($composeProjects);

        $progress->line("Stopping {$count} project(s) and add-on(s)…");
        $results = $this->docker->downMany($composeProjects);

        $progress->line('Stopping the router…');
        $this->router->down();

        return $results;
    }

    /**
     * Whether teardown() has anything to stop: a registered project or add-on
     * with containers, a shared project, or the router.
     */
    public function hasAnythingToTearDown(): bool
    {
        if ($this->sharing->slugs() !== []) {
            return true;
        }

        if (! $this->docker->available()) {
            return false;
        }

        $composeProjects = rescue(fn () => $this->composeProjectsWithContainers(), [], report: false);

        return $composeProjects !== [] || $this->router->isRunning();
    }

    /**
     * Whether any of the project's containers is running, asking Docker
     * again rather than trusting an earlier answer.
     */
    private function isRunning(Project $project): bool
    {
        return in_array($project->composeProjectName(), $this->docker->runningComposeProjects(), true);
    }

    /**
     * Compose projects of registered projects and add-ons that have containers
     * (in any state). Projects Dockyard does not know are never touched.
     *
     * @return list<string>
     */
    private function composeProjectsWithContainers(): array
    {
        $withContainers = array_keys($this->docker->freshContainersByComposeProject());
        $known = Project::all()->toBase()->map->composeProjectName()->merge($this->addons->composeProjectNames());

        return $known->intersect($withContainers)->values()->all();
    }

    /**
     * Browsers try [::1] before 127.0.0.1. A Vite port published on
     * 127.0.0.1 alone leaves [::1] to whatever else listens there (another
     * `npm run dev`), and the browser loads the assets from it instead,
     * which fails over HTTPS.
     */
    private function warnAboutTakenVitePorts(Project $project, ComposeReport $report): void
    {
        foreach ($report->vitePortsOnlyOnIpv4Loopback() as $port) {
            if ($this->host->listensOnIpv6Loopback($port)) {
                $this->warnings->add(new Message('Another server on this Mac listens on [::1]::port, the port the Vite dev server of :name publishes on 127.0.0.1. Browsers try [::1] first, so they may load the assets from that server: stop it or give Vite another port.', ['port' => $port, 'name' => $project->name]));
            }
        }
    }
}
