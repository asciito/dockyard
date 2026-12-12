<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Router\Router;
use App\Dockyard\Settings;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\ProgressWriter;
use App\Models\Project;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * What a project's site looks like from the outside: its address through the
 * router, whether the app answers there, and the thumbnail of its page.
 */
final class SitePreview
{
    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly ProjectPublisher $publisher,
        private readonly ComposeOverride $override,
        private readonly Router $router,
        private readonly Settings $settings,
        private readonly Paths $paths,
    ) {}

    /**
     * The site's address through the router, with the scheme it is served
     * on and the router's port when it is not the default.
     */
    public function url(Project $project): string
    {
        return $this->router->siteUrl($project->domain(), $this->publisher->isSecured($project));
    }

    /**
     * Request the site through the router, the same way the browser would.
     * The site is reachable when the app itself answers, whatever the status:
     * its own error pages still render. It is not when the connection fails or
     * the answer comes from the router (the X-Dockyard-Error header, e.g. 502
     * while the containers are down). TLS is not verified: trusting the CA is
     * reported separately.
     *
     * @return array{reachable: bool, status: int|null, error: Message|null}
     */
    public function probe(Project $project): array
    {
        try {
            $response = $this->request()->get($this->url($project));
        } catch (ConnectionException $e) {
            return $this->outcome($e);
        }

        return $this->outcome($response);
    }

    /**
     * Probe the sites of $projects all at once, as probe() does one: the
     * whole check takes as long as the slowest site.
     *
     * @param  list<Project>  $projects
     * @return array<string, array{reachable: bool, status: int|null, error: Message|null}> by slug
     */
    public function probeMany(array $projects): array
    {
        if ($projects === []) {
            return [];
        }

        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (Project $project) => $this->request($pool->as($project->slug))->get($this->url($project)),
            $projects,
        ));

        $probes = [];

        foreach ($projects as $project) {
            $response = $responses[$project->slug];

            if ($response instanceof Throwable && ! $response instanceof ConnectionException) {
                throw $response;
            }

            $probes[$project->slug] = $this->outcome($response);
        }

        return $probes;
    }

    /**
     * The request probe() sends. A redirect is the app answering; following
     * it would let a project point Dockyard at any address on the Mac or the
     * network.
     */
    private function request(?PendingRequest $request = null): PendingRequest
    {
        return ($request ?? Http::createPendingRequest())->withoutVerifying()->withoutRedirecting()->connectTimeout(2)->timeout(5);
    }

    /**
     * What the answer to a probe says about the site.
     *
     * @return array{reachable: bool, status: int|null, error: Message|null}
     */
    private function outcome(Response|ConnectionException $response): array
    {
        if ($response instanceof ConnectionException) {
            return ['reachable' => false, 'status' => null, 'error' => new Message('The site did not answer: :reason', ['reason' => $response->getMessage()])];
        }

        $routerError = $response->header('X-Dockyard-Error') !== '';

        return [
            'reachable' => ! $routerError,
            'status' => $response->status(),
            'error' => $routerError ? new Message('The Dockyard router answered :status: the app did not respond.', ['status' => $response->status()]) : null,
        ];
    }

    /**
     * Capture the site's thumbnail, but only while the app answers. Concurrent
     * captures of the same project are skipped rather than queued.
     *
     * @throws DockyardException when the site does not answer or the capture fails
     */
    public function snapshot(string $slug, ?callable $output = null): string
    {
        $project = Project::findBySlugOrFail($slug);
        $probe = $this->probe($project);

        if (! $probe['reachable']) {
            throw new DockyardException(':name is not reachable through the router, so no thumbnail was taken. :reason', ['name' => $project->name, 'reason' => $probe['error'] ?? '']);
        }

        $errors = $this->snapshotMany([$project], $output);

        if (($errors[$slug] ?? null) !== null) {
            throw new DockyardException('The thumbnail of :slug could not be captured: :error', ['slug' => $slug, 'error' => $errors[$slug]]);
        }

        return $this->paths->thumbnail($slug);
    }

    /**
     * Capture the thumbnails of $projects in one browser run, without
     * probing them first: the caller already did. A project whose capture
     * is already under way is skipped and left out of the result.
     *
     * @param  list<Project>  $projects
     * @return array<string, string|null> slug => why its capture failed, or null when it was saved
     */
    public function snapshotMany(array $projects, ?callable $output = null): array
    {
        $this->paths->ensure();
        $locks = [];
        $sites = [];

        foreach ($projects as $project) {
            $lock = FileLock::acquire($this->paths->thumbnailLock($project->slug));

            if ($lock === null) {
                ProgressWriter::to($output)->line("A thumbnail of {$project->name} is already being captured.");

                continue;
            }

            $locks[] = $lock;
            $sites[] = [
                'slug' => $project->slug,
                'url' => $this->url($project),
                'forwards' => $this->override->viteForwards($this->compose->inspect($project), $project->slug),
            ];
        }

        try {
            return $this->router->snapshots($sites, $output);
        } finally {
            array_walk($locks, fn (FileLock $lock) => $lock->release());
        }
    }

    /**
     * @return array{path: string, updated_at: int}|null
     */
    public function thumbnail(Project $project): ?array
    {
        $path = $this->paths->thumbnail($project->slug);
        clearstatcache(true, $path);

        return is_file($path) ? ['path' => $path, 'updated_at' => (int) filemtime($path)] : null;
    }

    /**
     * Whether the thumbnail is due for a refresh. A `thumbnail_interval` of 0
     * minutes disables automatic captures.
     */
    public function thumbnailIsStale(Project $project): bool
    {
        $minutes = $this->settings->thumbnailInterval();

        if ($minutes <= 0) {
            return false;
        }

        $thumbnail = $this->thumbnail($project);

        return $thumbnail === null || $thumbnail['updated_at'] < now()->subMinutes($minutes)->getTimestamp();
    }
}
