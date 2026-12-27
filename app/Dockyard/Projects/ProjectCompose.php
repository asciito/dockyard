<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Compose\ComposeFiles;
use App\Dockyard\Compose\ComposeInspector;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Compose\ComposeResolver;
use App\Dockyard\Compose\ComposeTemplate;
use App\Dockyard\Compose\CustomOverride;
use App\Dockyard\Compose\NodeServices;
use App\Dockyard\Compose\PortMapping;
use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Detection\Framework;
use App\Dockyard\Detection\ProjectDetector;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Support\FolderPath;
use App\Dockyard\Support\HostUser;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Models\Project;

/**
 * Which compose files a project runs with: its own or the one Dockyard
 * generated for it, the folder's project override on top of either,
 * Dockyard's override and the user's custom override.
 * It reads them as Compose does (ComposeResolver) when the docker CLI is
 * there, and on its own otherwise. The last reading is kept in the
 * project's `compose_model`, only the part Dockyard reads (readPart()),
 * with a fingerprint of the files' contents and of the folder's `.env`:
 * Compose is asked again only when one of them changed, on registering,
 * on a sync and on starting, never to draw a page that saw them unchanged.
 *
 * @phpstan-type Reading array{fingerprint: string, model?: array<array-key, mixed>, error?: mixed}
 */
final class ProjectCompose
{
    public function __construct(
        private readonly ProjectDetector $detector,
        private readonly ComposeFiles $composeFiles,
        private readonly ComposeInspector $inspector,
        private readonly ComposeResolver $resolver,
        private readonly ProjectServices $services,
        private readonly ComposeTemplate $templates,
        private readonly CustomOverride $custom,
        private readonly Paths $paths,
        private readonly Host $host,
    ) {}

    /**
     * The project's language and framework: the one remembered in the
     * database, detected again only when the folder's manifests changed
     * since. A folder that no longer exists keeps the remembered one.
     */
    public function stack(Project $project): DetectedStack
    {
        $remembered = $project->rememberedStack();
        $detectedAt = $project->stack_detected_at;

        if ($remembered !== null && $detectedAt !== null && ! $this->detector->changedSince($project->path, $detectedAt->getTimestamp())) {
            return $remembered;
        }

        $now = now();
        $stack = $this->detector->detect($project->path);
        $project->rememberStack($stack, $now);

        return $stack;
    }

    /**
     * Read the compose files the project runs with (see projectFiles()), with
     * the routing its saved settings give (ProjectServices::configure()):
     * the stack's default port is the upstream port when nothing else gives
     * one. The last reading is reused while the files are the same, unless
     * $fresh asks Compose again.
     */
    public function inspect(Project $project, bool $fresh = false): ComposeReport
    {
        return $this->services->configure($project, $this->readProject($project, $fresh));
    }

    /**
     * The project's compose files as inspect() reads them, without its
     * saved settings.
     */
    private function readProject(Project $project, bool $fresh): ComposeReport
    {
        $files = $this->projectFiles($project);
        $fallbackPort = $this->stack($project)->defaultPort;

        if ($files === []) {
            return $this->inspector->inspect($project->path, $fallbackPort, $this->composeFile($project));
        }

        $reading = $project->compose_model;

        if (! $fresh && is_array($reading) && ($reading['fingerprint'] ?? null) === $this->fingerprint($project->path, $files)) {
            return $this->fromReading($project->path, $files, $reading, $fallbackPort);
        }

        $report = $this->read($project->path, $project->composeProjectName(), $files, $fallbackPort);
        $this->remember($project, $report);

        return $report;
    }

    /**
     * Read the compose files of a folder that may not be registered yet, as
     * Compose project $composeProject would run them: $file when given (a
     * generated compose), otherwise the folder's own. Compose is always
     * asked again.
     */
    public function readFolder(string $path, string $composeProject, ?int $fallbackPort, ?string $file = null): ComposeReport
    {
        $path = FolderPath::normalize($path);
        $files = $this->composeFiles->withProjectOverride($path, $file !== null ? self::existing($file) : $this->ownFiles($path));

        if ($files === []) {
            return $this->inspector->inspect($path, $fallbackPort, $file);
        }

        return $this->read($path, $composeProject, $files, $fallbackPort);
    }

    /**
     * The Node services of a generated compose file that Dockyard's override
     * runs with the ids of this Mac's user. A compose file of the user's is
     * left as it is.
     *
     * @return array{ids: string, services: non-empty-array<string, array{image: string, command: list<string>|null}>}|null
     */
    public function nodeAsHost(Project $project, ComposeReport $report): ?array
    {
        $ids = HostUser::ids();

        if ($ids === null || ! $project->hasGeneratedCompose()) {
            return null;
        }

        $services = NodeServices::runnableAsHost($report, $this->custom->services($project->slug));

        return $services === [] ? null : ['ids' => $ids, 'services' => $services];
    }

    /**
     * Whether the project's own Vite config says how it looks for changes,
     * so Dockyard's override leaves it alone.
     */
    public function setsPolling(Project $project): bool
    {
        return $this->templates->setsPolling($project->path);
    }

    /**
     * The services of the project that run Node as root in its folder and
     * that Dockyard's override leaves like that (NodeServices). The files
     * are read again, and the reading is not kept.
     *
     * @return list<string>
     */
    public function nodeAsRoot(Project $project): array
    {
        if (! is_dir($project->path)) {
            return [];
        }

        $isGenerated = $this->isGenerated($project);
        $report = $this->readFolder($project->path, $project->composeProjectName(), null, $isGenerated ? $this->composeFile($project) : null);
        $customized = $this->custom->services($project->slug);
        $fixed = $isGenerated ? array_keys(NodeServices::runnableAsHost($report, $customized)) : [];

        return array_values(array_diff(NodeServices::rootInFolder($report, $project->path, $customized), $fixed));
    }

    /**
     * Keep $report as the project's last reading of its compose files. A
     * report Dockyard read without asking Compose (no docker CLI, or YAML
     * not written yet) is not kept: the next reading asks.
     */
    public function remember(Project $project, ComposeReport $report): void
    {
        $files = $this->projectFiles($project);

        if ($files === [] || (! $report->resolved && $report->approximation === null)) {
            return;
        }

        $reading = ['fingerprint' => $this->fingerprint($project->path, $files)];
        $reading += $report->resolved ? ['model' => self::readPart($report->raw)] : ['error' => $report->approximation->toArray()];

        $project->rememberComposeReading($reading);
    }

    /**
     * The part of a resolved model that Dockyard reads (ComposeInspector,
     * ComposeReport, ComposeOverride), so the database never keeps what it
     * does not need, such as the interpolated `environment` of each
     * service: per service its image, whether it builds or has an
     * entrypoint, its user, its command when it is one of the drafts'
     * (another could hold a password), its ports, `expose`, the names of
     * its networks, `network_mode`, volumes and `dockyard.*` labels; the
     * name of each network and whether each volume is external.
     *
     * @param  array<array-key, mixed>  $model
     * @return array{services: array<array-key, array<string, mixed>>, networks: array<array-key, array{name?: mixed}|null>, volumes: array<array-key, array{external?: mixed}|null>}
     */
    private static function readPart(array $model): array
    {
        $services = [];

        foreach ((array) ($model['services'] ?? []) as $name => $definition) {
            $definition = is_array($definition) ? $definition : [];
            $service = array_intersect_key($definition, array_flip(['image', 'user', 'ports', 'expose', 'network_mode', 'volumes']));

            if (isset($definition['networks'])) {
                $service['networks'] = self::networkNames((array) $definition['networks']);
            }

            foreach (['build', 'entrypoint'] as $key) {
                if (isset($definition[$key])) {
                    $service[$key] = true;
                }
            }

            if (NodeServices::isDraftCommand($definition['command'] ?? null)) {
                $service['command'] = $definition['command'];
            }

            if (isset($definition['labels'])) {
                $service['labels'] = self::dockyardLabels((array) $definition['labels']);
            }

            $services[$name] = $service;
        }

        $networks = array_map(
            fn (mixed $network) => is_array($network) ? array_intersect_key($network, ['name' => true]) : null,
            (array) ($model['networks'] ?? []),
        );

        $volumes = array_map(
            fn (mixed $volume) => is_array($volume) ? array_intersect_key($volume, ['external' => true]) : null,
            (array) ($model['volumes'] ?? []),
        );

        return ['services' => $services, 'networks' => $networks, 'volumes' => $volumes];
    }

    /**
     * The networks a service joins without their settings (aliases,
     * addresses): a list stays as it is, a map keeps only its keys.
     *
     * @param  array<array-key, mixed>  $networks
     * @return array<array-key, mixed>
     */
    private static function networkNames(array $networks): array
    {
        return array_is_list($networks) ? $networks : array_fill_keys(array_keys($networks), null);
    }

    /**
     * The `dockyard.*` labels of a service, written as a map or as a
     * `key=value` list.
     *
     * @param  array<array-key, mixed>  $labels
     * @return list<mixed>|array<string, mixed>
     */
    private static function dockyardLabels(array $labels): array
    {
        if (array_is_list($labels)) {
            return array_values(array_filter($labels, fn (mixed $label) => str_starts_with((string) $label, 'dockyard.')));
        }

        return array_filter($labels, fn (string|int $key) => str_starts_with((string) $key, 'dockyard.'), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The compose files of the project itself, in the order Compose merges
     * them: the one Dockyard generated for it, or the folder's own, with the
     * folder's project override (`compose.dockyard.yml`) on top.
     *
     * @return list<string>
     */
    public function projectFiles(Project $project): array
    {
        $files = $this->isGenerated($project) ? self::existing($this->paths->generatedCompose($project->slug)) : $this->ownFiles($project->path);

        return $this->composeFiles->withProjectOverride($project->path, $files);
    }

    /**
     * The compose file the project runs with: the one generated by Dockyard
     * when it was registered with one, otherwise the project's own.
     */
    public function composeFile(Project $project): ?string
    {
        return $this->isGenerated($project) ? $this->paths->generatedCompose($project->slug) : $this->composeFiles->locate($project->path);
    }

    /**
     * Whether the project runs with a compose file Dockyard generated for
     * it, kept under ~/.dockyard/composes, instead of its own.
     */
    public function isGenerated(Project $project): bool
    {
        return $project->hasGeneratedCompose();
    }

    /**
     * The project's compose files (its own override, `COMPOSE_FILE` and its
     * project override included), Dockyard's override and, when it has
     * content, the user's custom override: merged in this order, so
     * Dockyard's wins over the project's and the user's over all.
     *
     * @return list<string>
     */
    public function composeFiles(Project $project): array
    {
        $files = $this->composeFilesWithoutCustomOverride($project);

        if ($files === []) {
            return [];
        }

        $custom = $this->custom->activeFile($project->slug);

        return $custom !== null && is_file($custom) ? [...$files, $custom] : $files;
    }

    /**
     * The project's compose file and Dockyard's override, leaving out the
     * user's custom override.
     *
     * @return list<string>
     */
    private function composeFilesWithoutCustomOverride(Project $project): array
    {
        $files = $this->projectFiles($project);

        if ($files === []) {
            return [];
        }

        return array_values(array_filter([...$files, $this->paths->override($project->slug)], is_file(...)));
    }

    /**
     * Whether draft() has a compose file for the stack: only Laravel,
     * WordPress and Vite have one.
     */
    public function canDraft(DetectedStack $stack): bool
    {
        return $this->templates->supports($stack);
    }

    /**
     * A starting compose file for a folder that has none, from the stub of
     * its detected stack.
     *
     * @throws DockyardException when there is none for its stack (see canDraft())
     */
    public function draft(string $path, string $slug): string
    {
        $path = FolderPath::normalize($path);
        $stack = $this->detector->detect($path);
        $vitePort = $stack->knownFramework() === Framework::Laravel && $this->templates->usesVite($path) ? $this->suggestVitePort($slug) : ComposeTemplate::VITE_PORT;

        return $this->templates->render($stack, $path, $vitePort);
    }

    /**
     * Keep $yaml as the generated compose file of $slug. It was validated
     * when it was read (ComposeInspector::inspectValidContents()).
     */
    public function writeGenerated(string $slug, string $yaml): void
    {
        $this->paths->ensure();
        PrivateFile::replace($this->paths->generatedCompose($slug), rtrim($yaml)."\n");
    }

    /**
     * Read $yaml as the new generated compose file of a project registered
     * without one, without writing it: its labels pick the upstream, and
     * registering the project with it (link()) writes it once accepted.
     *
     * @throws DockyardException when the project runs with its own compose file
     */
    public function inspectReplacement(Project $project, string $yaml): ComposeReport
    {
        if (! $this->isGenerated($project)) {
            throw new DockyardException('Only compose files generated by Dockyard can be edited here; edit the one in your project instead.');
        }

        return $this->inspector->inspectContents($project->path, $this->paths->generatedCompose($project->slug), $yaml, $this->stack($project)->defaultPort);
    }

    /**
     * The override Dockyard generated for the project, to show it, or null
     * when it was not written yet.
     */
    public function overrideContents(Project $project): ?string
    {
        $file = $this->paths->override($project->slug);

        return OptionalFile::read($file);
    }

    /**
     * The user's custom Compose override, created from a template when
     * missing, to open in their editor.
     */
    public function editableOverride(string $slug): string
    {
        return $this->custom->ensure(Project::findBySlugOrFail($slug));
    }

    /**
     * Whether the project folder has an `artisan` file: Laravel commands and
     * the shell profile only apply then.
     */
    public function isLaravel(Project $project): bool
    {
        return is_file("{$project->path}/artisan");
    }

    /**
     * $file alone, when it exists.
     *
     * @return list<string>
     */
    private static function existing(string $file): array
    {
        return is_file($file) ? [$file] : [];
    }

    /**
     * The folder's own compose files, in the order Compose merges them
     * (ComposeFiles::locateAll()).
     *
     * @return list<string>
     */
    private function ownFiles(string $path): array
    {
        return $this->composeFiles->locateAll($path);
    }

    /**
     * Ask Compose for the model of $files; when it cannot answer, read them
     * on Dockyard's own and say why the reading is approximate.
     *
     * @param  non-empty-list<string>  $files
     */
    private function read(string $path, string $composeProject, array $files, ?int $fallbackPort): ComposeReport
    {
        if (! $this->resolver->isAvailable()) {
            return $this->parse($path, $files, $fallbackPort);
        }

        try {
            $model = $this->resolver->resolve($path, $composeProject, $files);
        } catch (DockyardException $e) {
            return $this->parse($path, $files, $fallbackPort, self::approximation($e->reason));
        }

        return $this->inspector->inspectModel($path, $files[0], $model, $fallbackPort, resolved: true);
    }

    /**
     * The report of a kept reading: the model Compose resolved, or the
     * files read again on Dockyard's own, with why Compose could not.
     *
     * @param  non-empty-list<string>  $files
     * @param  Reading  $reading
     */
    private function fromReading(string $path, array $files, array $reading, ?int $fallbackPort): ComposeReport
    {
        if (isset($reading['model'])) {
            return $this->inspector->inspectModel($path, $files[0], $reading['model'], $fallbackPort, resolved: true);
        }

        return $this->parse($path, $files, $fallbackPort, Message::fromArray($reading['error'] ?? null));
    }

    /**
     * Read $files without Compose.
     *
     * @param  non-empty-list<string>  $files
     */
    private function parse(string $path, array $files, ?int $fallbackPort, ?Message $approximation = null): ComposeReport
    {
        return $this->inspector->inspectFiles($path, $files, $fallbackPort, $approximation);
    }

    private static function approximation(Message $reason): Message
    {
        return new Message('Compose could not read the compose file, so Dockyard read it on its own and may miss override files, included files or variables. :reason', ['reason' => $reason]);
    }

    /**
     * What the reading depends on: the contents of $files and of the
     * folder's `.env`, whose variables Compose interpolates.
     *
     * @param  list<string>  $files
     */
    private function fingerprint(string $path, array $files): string
    {
        $parts = [];

        foreach ([...$files, rtrim($path, '/').'/.env'] as $file) {
            $parts[] = $file.'='.(is_file($file) ? hash_file('xxh128', $file) : '-');
        }

        return hash('xxh128', implode("\n", $parts));
    }

    /**
     * The first port from ComposeTemplate::VITE_PORT that nothing on this Mac
     * listens on, on 127.0.0.1 or [::1], and that no other generated compose
     * publishes, so several projects can run Vite at once.
     *
     * @throws DockyardException when every port up to PortMapping::LAST_PORT is taken
     */
    private function suggestVitePort(string $slug): int
    {
        $published = collect(glob($this->paths->generatedComposeFiles()) ?: [])
            ->reject(fn (string $file) => $file === $this->paths->generatedCompose($slug))
            ->flatMap(fn (string $file) => $this->loopbackPorts($file))
            ->all();

        for ($port = ComposeTemplate::VITE_PORT; $port <= PortMapping::LAST_PORT; $port++) {
            if (! in_array($port, $published, true) && ! $this->host->portInUse($port)) {
                return $port;
            }
        }

        throw HostPorts::noFreePort(ComposeTemplate::VITE_PORT);
    }

    /**
     * Host ports a generated compose file publishes on 127.0.0.1.
     *
     * @return list<int>
     */
    private function loopbackPorts(string $file): array
    {
        if (! preg_match_all('/127\.0\.0\.1:(\d+):/', (string) file_get_contents($file), $matches)) {
            return [];
        }

        return array_map(intval(...), $matches[1]);
    }
}
