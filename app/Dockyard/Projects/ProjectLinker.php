<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Addons\Addons;
use App\Dockyard\Compose\ComposeFiles;
use App\Dockyard\Compose\ComposeInspector;
use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Detection\ProjectDetector;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\InvalidComposeException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Settings;
use App\Dockyard\Support\ComposeSource;
use App\Dockyard\Support\DisplayName;
use App\Dockyard\Support\FolderPath;
use App\Dockyard\Support\FreeName;
use App\Dockyard\Support\LinkPreview;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\ServiceChoice;
use App\Dockyard\Support\ServiceSource;
use App\Dockyard\Support\Slug;
use App\Dockyard\Support\Warnings;
use App\Models\Project;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\File;

/**
 * Registers projects, previews and imports folders, and changes what the
 * user can edit of a registered one.
 */
final class ProjectLinker
{
    public function __construct(
        private readonly ProjectLocator $locator,
        private readonly ProjectDetector $detector,
        private readonly ComposeFiles $composeFiles,
        private readonly ComposeInspector $inspector,
        private readonly ComposeOverride $override,
        private readonly ProjectCompose $compose,
        private readonly ProjectPublisher $publisher,
        private readonly ProjectServices $services,
        private readonly ProjectRemover $remover,
        private readonly Docker $docker,
        private readonly Addons $addons,
        private readonly Settings $settings,
        private readonly Paths $paths,
        private readonly Warnings $warnings,
        private readonly Operations $operations,
        private readonly Runtimes $runtimes,
    ) {}

    /**
     * Register (or re-register) the project in $path. The slug comes from the
     * folder name unless $name is given; a folder already registered keeps its
     * slug, which only ProjectRenamer::rename() changes. Registering a slug
     * that already exists overwrites it when the folder is the same, or when
     * $force is set: then the other folder's project is removed as
     * ProjectRemover::unlink() would, and the new one inherits nothing from
     * it.
     *
     * The project's compose file is never modified. A folder without one can
     * be registered with $compose (e.g. an edited draftCompose()), which is
     * kept under ~/.dockyard/composes. A folder the Docker in use cannot see
     * is registered with a warning: starting it is refused until it can.
     */
    public function link(
        string $path,
        ?string $name = null,
        ?string $upstreamService = null,
        ?int $upstreamPort = null,
        ?bool $https = null,
        bool $force = false,
        ?string $compose = null,
    ): Project {
        $path = self::folder($path);

        if (! is_dir($path)) {
            throw DockyardException::missingFolder($path);
        }

        [$name, $slug] = $this->identity($path, $name, $this->locator->at($path));

        if ($upstreamPort !== null) {
            Upstream::assertPort($upstreamPort);
        }

        $existing = Project::findBySlug($slug);
        $this->assertNameAvailable($slug, $path, $existing, $force);

        // The entry of this folder is updated and keeps when it was created;
        // one of another folder ($force) is replaced.
        $previous = $existing !== null && $this->isSameFolder($existing, $path) ? $existing : null;
        $replaced = $previous === null ? $existing : null;

        $detectedAt = now();
        $stack = $this->detector->detect($path);
        $generated = $compose !== null || $this->reusesGenerated($path, $slug, $replaced === null);

        // A $compose given is read without Compose, and its name waits until
        // the replaced project's containers are gone.
        $runsAs = $compose === null ? $this->composeProjectFor($slug, $previous, $replaced, $generated) : null;
        $report = $this->inspect($path, $slug, $runsAs ?? $slug, $stack, $compose, reuseGenerated: $replaced === null);

        if (! $report->isValid()) {
            throw new InvalidComposeException($report);
        }

        $this->services->assertAliasesAvailable(
            $this->services->reportAliases($slug, $this->services->configure($previous ?? new Project(['slug' => $slug]), $report)),
            except: $this->locator->at($path),
        );

        $upstream = Upstream::resolve($report, $stack, $previous, $upstreamService, $upstreamPort);

        // Its volumes and images go only once the new entry is saved.
        if ($replaced !== null) {
            $this->remover->takeDown($replaced, timeout: 5, withVolumesAndImages: false);
        }

        $project = $previous ?? new Project(['slug' => $slug]);

        $project->fill([
            'name' => $name,
            'path' => $path,
            'https' => $https ?? $previous->https ?? $this->settings->httpsByDefault(),
            'compose_source' => $generated ? ComposeSource::Generated : ComposeSource::Project,
            'compose_project' => $compose === null ? $runsAs : $this->composeProjectFor($slug, $previous, $replaced, $generated),
            'stack' => $stack->toArray(),
            'stack_detected_at' => $detectedAt,
        ]);

        return $this->persist($project, $upstream, $report, $compose, $replaced);
    }

    /**
     * What link() would do with the folder in $path under $name, without
     * writing anything. The name is checked even when there is no folder
     * yet, or it does not exist: then there is no stack nor compose report.
     *
     * @throws DockyardException when the name has no usable characters
     */
    public function preview(string $path, ?string $name = null): LinkPreview
    {
        $path = self::folder($path);
        $registered = $path === '' ? null : $this->locator->at($path);
        [$name, $slug, $changesSlug] = $this->proposedIdentity($path, $name, $registered);
        $existing = Project::findBySlug($slug);
        $stack = null;
        $report = null;

        if ($path !== '' && is_dir($path)) {
            $stack = $this->detector->detect($path);
            $report = $this->inspector->inspect($path, $stack->defaultPort);
        }

        // A registered folder keeps the compose Dockyard generated for it.
        $lacksCompose = $report !== null && $report->file === null && ! ($registered?->hasGeneratedCompose() ?? false);
        $canDraft = $stack !== null && $this->compose->canDraft($stack);

        return new LinkPreview(
            path: $path,
            name: $name,
            slug: $slug,
            stack: $stack,
            report: $report,
            freedPorts: $report !== null ? $this->override->freedPorts($report, $this->settings->routerPorts()) : [],
            registered: $registered,
            changesRegisteredSlug: $changesSlug,
            conflict: $existing !== null && ! $this->isSameFolder($existing, $path) ? $existing->path : null,
            reserved: Slug::isReserved($slug),
            takenByAddon: $this->addons->findByName($slug) !== null,
            generatesCompose: $lacksCompose && $canDraft,
            needsCompose: $lacksCompose && ! $canDraft,
        );
    }

    /**
     * What registering each subfolder of $folder with its own compose file
     * would do, by folder name; hidden folders are skipped. A subfolder
     * whose slug an earlier one of the list takes counts as taken, like
     * one another registered folder uses (LinkPreview::importBlocker()).
     *
     * @return list<LinkPreview>
     */
    public function importable(string $folder): array
    {
        $folder = self::folder($folder);
        $subfolders = is_dir($folder) ? File::directories($folder) : [];
        sort($subfolders, SORT_NATURAL | SORT_FLAG_CASE);
        $previews = [];
        $slugs = [];

        foreach ($subfolders as $subfolder) {
            if ($this->composeFiles->locateAll($subfolder) === []) {
                continue;
            }

            try {
                $preview = $this->preview($subfolder);
            } catch (DockyardException) {
                continue;
            }

            if (isset($slugs[$preview->slug]) && ! $preview->relinks()) {
                $preview = $preview->takenBy($slugs[$preview->slug]);
            }

            $slugs[$preview->slug] ??= $preview->path;
            $previews[] = $preview;
        }

        return $previews;
    }

    /**
     * Refuse the name link() would give the folder in $path, before anything
     * else is asked or generated for it.
     *
     * @throws DockyardException when the name is reserved, used by another folder, by an add-on or as the network alias of another project's service, or when the path is empty
     */
    public function assertCanLink(string $path, ?string $name = null, bool $force = false): void
    {
        $path = self::folder($path);

        if ($path === '') {
            throw DockyardException::missingFolder($path);
        }

        [, $slug] = $this->identity($path, $name, $this->locator->at($path));

        $this->assertNameAvailable($slug, $path, Project::findBySlug($slug), $force);
    }

    /**
     * Update user-editable attributes of a registered project and publish
     * it again. Only the keys given change; a name with nothing left once
     * cleaned keeps the current one. The upstream service must be one of the
     * compose file's services.
     *
     * @param  array{name?: string, upstream_service?: ?string, upstream_port?: ?int}  $attributes
     *
     * @throws DockyardException when the service or the port is not valid
     */
    public function update(string $slug, array $attributes): Project
    {
        $project = Project::findBySlugOrFail($slug);

        $name = DisplayName::clean((string) ($attributes['name'] ?? ''));

        if ($name !== '') {
            $project->name = $name;
        }

        $web = $project->webService;
        $service = $web?->name;
        $port = $web?->port;

        if (array_key_exists('upstream_service', $attributes)) {
            Upstream::assertRoutable($this->compose->inspect($project), $attributes['upstream_service']);

            $service = (string) $attributes['upstream_service'];
        }

        if (array_key_exists('upstream_port', $attributes)) {
            $port = (int) $attributes['upstream_port'];
            Upstream::assertPort($port);
        }

        // Only a service or port that changes becomes the user's choice:
        // saving the form as it was leaves the compose in charge of them.
        $chosen = $service !== null && [$service, $port] !== [$web?->name, $web?->port];

        $project->getConnection()->transaction(function () use ($project, $chosen, $service, $port): void {
            $project->save();

            if ($chosen) {
                $project->pointDomainAt((string) $service, $port, ServiceSource::User);
            }
        });

        $this->publisher->publish($project);

        return $project;
    }

    /**
     * Save $choice as the user's for $service and publish the project again:
     * its override and site are rewritten and Caddy reloads.
     *
     * @throws DockyardException when the service, the subdomain or the port is not valid
     */
    public function configureService(string $slug, string $service, ServiceChoice $choice): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $report = $this->compose->inspect($project);

        $this->services->choose($project, $report, $service, $this->services->validate($project, $report, $service, $choice));
        $this->publisher->publish($project);

        return $project;
    }

    /**
     * Forget what the user chose for $service, so the compose file decides
     * again, and publish the project.
     */
    public function resetService(string $slug, string $service): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $report = $this->compose->inspect($project);

        $this->services->reset($project, $report, $this->compose->stack($project), $service);
        $this->publisher->publish($project);

        return $project;
    }

    /**
     * Mark the project to start when Dockyard opens, or unmark it. It only
     * writes the registry.
     */
    public function startOnLaunch(string $slug, bool $enabled = true): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $project->update(['start_on_launch' => $enabled]);

        return $project;
    }

    /**
     * A slug is free when Dockyard does not use it itself, no other folder is
     * registered with it (unless $force replaces that one), no add-on is
     * called the same and no service of another project takes it as its
     * alias: all of them are hosts on the shared network.
     */
    public function assertNameAvailable(string $slug, string $path, ?Project $existing, bool $force): void
    {
        if (Slug::isReserved($slug)) {
            throw new DockyardException('The name [:slug] is reserved by Dockyard. Register the folder under another name with --name (or the name field).', ['slug' => $slug]);
        }

        if ($existing !== null && ! $this->isSameFolder($existing, $path) && ! $force) {
            throw new DockyardException('The name [:slug] is already used by :path. Register this folder under another name with --name (or the name field), or replace that one with --force (or “Overwrite”).', ['slug' => $slug, 'path' => $existing->path]);
        }

        if ($this->addons->findByName($slug) !== null) {
            throw new DockyardException('The name [:slug] is used by an add-on. Names are hosts on the shared network, so choose another one.', ['slug' => $slug]);
        }

        $owner = $this->services->aliasOwner($slug, except: $this->locator->at($path));

        if ($owner !== null) {
            throw new DockyardException('The name [:slug] is the network alias of a service of the project [:project]. Names are hosts on the shared network, so choose another one.', ['slug' => $slug, 'project' => $owner->slug]);
        }
    }

    /**
     * The display name and slug link() registers the folder in $path with.
     * A folder already registered keeps its slug and, without a $name, its
     * display name; a name that would change the slug is refused, because
     * changing the domain is what ProjectRenamer::rename() is for.
     *
     * @return array{0: string, 1: string}
     *
     * @throws DockyardException when $name would give a registered folder another slug
     */
    private function identity(string $path, ?string $name, ?Project $registered): array
    {
        [$name, $slug, $changesSlug] = $this->proposedIdentity($path, $name, $registered);

        if ($changesSlug) {
            throw new DockyardException('This folder is already registered as [:slug]. Use `dockyard rename` (or “Change domain” in the app) to change its name and domain.', ['slug' => $slug]);
        }

        return [$name, $slug];
    }

    /**
     * Like identity(), but a name that would change the slug of a registered
     * folder is flagged instead of refused: then the folder's own name and
     * slug come back.
     *
     * @return array{0: string, 1: string, 2: bool} the name, the slug and whether $name would change the slug
     *
     * @throws DockyardException when the name has no usable characters
     */
    private function proposedIdentity(string $path, ?string $name, ?Project $registered): array
    {
        $name = DisplayName::clean($name ?? '');

        if ($registered === null) {
            $name = $name !== '' ? $name : DisplayName::clean(basename($path));

            return [$name, Slug::make($name), false];
        }

        if ($name === '') {
            return [$registered->name, $registered->slug, false];
        }

        if ($name !== $registered->name && Slug::make($name) !== $registered->slug) {
            return [$registered->name, $registered->slug, true];
        }

        return [$name, $registered->slug, false];
    }

    /**
     * The report of the compose to register. A $compose given is read as the
     * project's generated compose before it is written; without one, the
     * folder's own compose wins over a generated one left from an earlier
     * registration, unless that one belongs to the project being replaced
     * (!$reuseGenerated). Compose reads the files as $composeProject, the
     * name the project runs with.
     */
    public function inspect(string $path, string $slug, string $composeProject, DetectedStack $stack, ?string $compose, bool $reuseGenerated = true): ComposeReport
    {
        $generated = $this->paths->generatedCompose($slug);

        if ($compose !== null) {
            return $this->inspector->inspectValidContents($path, $generated, $compose, $stack->defaultPort);
        }

        if ($this->reusesGenerated($path, $slug, $reuseGenerated)) {
            return $this->compose->readFolder($path, $composeProject, $stack->defaultPort, $generated);
        }

        return $this->compose->readFolder($path, $composeProject, $stack->defaultPort);
    }

    /**
     * Whether inspect() reads the compose Dockyard generated for $slug: the
     * folder has none of its own and $reuseGenerated allows it.
     */
    private function reusesGenerated(string $path, string $slug, bool $reuseGenerated): bool
    {
        return $this->composeFiles->locate($path) === null && $reuseGenerated && is_file($this->paths->generatedCompose($slug));
    }

    /**
     * The Compose project to store for a project linked as $slug, or null
     * when it is the slug. The same folder keeps the one it had, whatever its
     * compose. Otherwise a generated compose, whose containers Dockyard owns,
     * gets a name no containers or volumes use yet; the folder's own compose
     * runs as the slug, so it finds the volumes of an earlier registration,
     * unless another project (one renamed from this slug) runs as it.
     */
    private function composeProjectFor(string $slug, ?Project $previous, ?Project $replaced, bool $generated): ?string
    {
        $others = Project::all()->reject(fn (Project $other) => in_array($other->slug, [$previous?->slug, $replaced?->slug], true));
        $usedByOthers = fn (string $composeProject) => $others->contains(fn (Project $other) => $other->composeProjectName() === $composeProject);

        $composeProject = match (true) {
            $previous !== null => $previous->composeProjectName(),
            $generated => $this->freeComposeProject($slug, $usedByOthers),
            default => FreeName::first($slug, $usedByOthers),
        };

        return $composeProject === $slug ? null : $composeProject;
    }

    /**
     * The slug, or `<slug>-1`, `<slug>-2`… when containers or volumes already
     * use that name or $usedByOthers says another project does, so a new
     * generated project never inherits them. When Docker does not answer,
     * only $usedByOthers is checked and a warning says so.
     *
     * @param  callable(string): bool  $usedByOthers
     */
    private function freeComposeProject(string $slug, callable $usedByOthers): string
    {
        try {
            // PHP turns a key that looks like a number into an integer.
            $withContainers = array_map(strval(...), array_keys($this->docker->containersByComposeProjectOrFail()));

            $taken = fn (string $composeProject) => in_array($composeProject, $withContainers, true)
                || $this->docker->volumesOf($composeProject) !== []
                || $usedByOthers($composeProject);

            return FreeName::first($slug, $taken);
        } catch (DockyardException) {
            $composeProject = FreeName::first($slug, $usedByOthers);
            $this->warnings->add(new Message('Docker did not answer, so Dockyard could not check that no old containers or volumes use the name [:name]. If some do, the project will start with them.', ['name' => $composeProject]));

            return $composeProject;
        }
    }

    /**
     * Remove the volumes and images of $replaced, already stopped and no
     * longer registered. The new entry is saved by then, so a failure only
     * warns: what is left can be removed by hand.
     */
    private function removeVolumesAndImages(Project $replaced): void
    {
        try {
            $this->remover->takeDown($replaced, timeout: 5, withVolumesAndImages: true);
        } catch (DockyardException $e) {
            $this->warnings->add(new Message('The volumes and images of :name could not be removed.', ['name' => $replaced->name], $e->reason->detail));
        }
    }

    /**
     * Save the project with its web service, in place of $replaced when
     * given, and only then write its files. The database refuses a slug or a
     * folder that another process registered since link() checked them, and
     * then nothing has changed.
     */
    private function persist(Project $project, Upstream $upstream, ComposeReport $report, ?string $compose, ?Project $replaced): Project
    {
        $this->compose->remember($project, $report);

        try {
            $project->getConnection()->transaction(function () use ($project, $upstream, $replaced): void {
                $replaced?->delete();
                $project->save();
                $project->pointDomainAt($upstream->service, $upstream->port, $upstream->source);
            });
        } catch (UniqueConstraintViolationException) {
            throw new DockyardException('Another Dockyard process registered [:slug] or the folder :path at the same time. Try again.', ['slug' => $project->slug, 'path' => $project->path]);
        }

        if ($replaced?->hasGeneratedCompose()) {
            $this->removeVolumesAndImages($replaced);
        }

        if ($replaced !== null) {
            $this->remover->forgetFiles($replaced->slug, keepOperation: $this->runsAs(OperationKey::project($replaced->slug)));
        }

        if ($compose !== null) {
            $this->compose->writeGenerated($project->slug, $compose);
        }

        $this->publisher->publish($project, $report);

        if (! $this->runtimes->sees($project->path)) {
            $this->warnings->add(Runtimes::unsharedFolder($project->path));
        }

        return $project;
    }

    /**
     * Whether this process is the one running the operation: it claimed it,
     * which records its PID in the running state. A link from the terminal
     * holds the lock without running the operation.
     */
    private function runsAs(OperationKey $key): bool
    {
        $state = $this->operations->state($key);

        return $state->running && $state->pid === getmypid();
    }

    private function isSameFolder(Project $project, string $path): bool
    {
        return $project->path === $path;
    }

    /**
     * $path as the registry stores it, or '' when it is empty:
     * realpath('') is the working directory, and no folder is not that one.
     */
    private static function folder(string $path): string
    {
        return $path === '' ? '' : FolderPath::normalize($path);
    }
}
