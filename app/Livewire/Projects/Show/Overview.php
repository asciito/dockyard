<?php

namespace App\Livewire\Projects\Show;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\OperationRequest;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Support\ContainerStatus;
use App\Models\Project;
use App\View\Components\Dock\State;
use App\View\LocalTime;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The General tab: the containers and the buttons of each service, where
 * Caddy routes the project, its thumbnail, HTTPS, starting it when Dockyard
 * opens, the folder, the domain and the removal.
 */
class Overview extends Tab
{
    public string $name = '';

    public ?string $upstreamService = null;

    public ?int $upstreamPort = null;

    public bool $confirmingRemove = false;

    /**
     * Remove the project from the registry and leave its containers running
     * (`dockyard unlink --keep-running`).
     */
    public bool $keepRunning = false;

    public function mount(): void
    {
        $project = $this->project();

        $this->fill([
            'name' => $project->name,
            'upstreamService' => $project->webService?->name,
            'upstreamPort' => $project->webService?->port,
        ]);
    }

    public function start(string $service): void
    {
        $this->controlService($service, OperationLabel::StartingService);
    }

    public function stop(string $service): void
    {
        $this->controlService($service, OperationLabel::StoppingService);
    }

    public function restart(string $service): void
    {
        $this->controlService($service, OperationLabel::RestartingService);
    }

    /**
     * Save the name, web service and port in the background: checking the
     * service asks Docker, and publishing reloads Caddy.
     */
    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:'.Project::MAX_NAME_LENGTH],
            'upstreamService' => ['required', 'string'],
            'upstreamPort' => ['required', 'integer', 'min:1', 'max:65535'],
        ], [], ['name' => __('name'), 'upstreamService' => __('service'), 'upstreamPort' => __('port')]);

        $this->operateOnProject(OperationLabel::SavingConfiguration, [
            'dockyard:update',
            "--name={$this->name}",
            "--service={$this->upstreamService}",
            "--port={$this->upstreamPort}",
            '--',
            $this->slug,
        ]);
    }

    /**
     * Suggest the port the chosen service declares (its `dockyard.port`
     * label, a common web port or its first port), when it declares one.
     */
    public function updatedUpstreamService(?string $value, Dockyard $dockyard): void
    {
        $this->attempt(function () use ($value, $dockyard) {
            $port = $dockyard->inspect($this->project())->declaredPort((string) $value);

            if ($port !== null) {
                $this->upstreamPort = $port;
            }
        });
    }

    public function toggleHttps(): void
    {
        if ($this->project()->https) {
            $this->operateOnProject(OperationLabel::TurningHttpsOff, ['dockyard:secure', '--off', '--', $this->slug]);

            return;
        }

        $this->operateOnProject(OperationLabel::IssuingCertificate, ['dockyard:secure', '--', $this->slug]);
    }

    /**
     * Mark or unmark the project to start when Dockyard opens. It only
     * writes the registry, so it runs in the request.
     */
    public function toggleStartOnLaunch(Dockyard $dockyard): void
    {
        $this->attempt(fn () => $dockyard->startOnLaunch($this->slug, ! $this->project()->start_on_launch));
        $this->forgetProject();
    }

    public function regenerateCertificate(): void
    {
        $this->operateOnProject(OperationLabel::RegeneratingCertificate, ['dockyard:secure', '--regenerate', '--', $this->slug]);
    }

    public function captureThumbnail(): void
    {
        $this->operate(OperationKey::thumbnail($this->slug), OperationLabel::CapturingThumbnail, ['dockyard:snapshot', '--', $this->slug]);
    }

    /**
     * Remove the project in the background: stopping its containers can take
     * a while. The page goes back to the list once it is gone
     * (Show::hydrate()).
     */
    public function remove(): void
    {
        $command = ['dockyard:unlink'];

        if ($this->keepRunning) {
            $command[] = '--keep-running';
        }

        $this->confirmingRemove = false;
        $this->keepRunning = false;
        $this->operateOnProject(OperationLabel::Removing, [...$command, '--', $this->slug]);
    }

    public function revealProject(): void
    {
        $this->attempt(fn () => $this->reveal($this->project()->path));
    }

    public function openInEditor(Dockyard $dockyard): void
    {
        $this->attempt(fn () => $dockyard->openInEditor($this->project()->path));
    }

    public function openTerminal(Dockyard $dockyard): void
    {
        $this->attempt(fn () => $dockyard->openTerminal($this->project()->path));
    }

    public function render(Dockyard $dockyard, Operations $operations, LocalTime $localTime): View
    {
        $project = $this->project();
        $report = $dockyard->inspect($project);
        $services = array_keys($report->services);
        $thumbnail = $dockyard->thumbnail($project);
        $capture = $operations->state(OperationKey::thumbnail($this->slug));
        $certificate = $dockyard->certificate($project);
        $expiresAt = $certificate['expires_at'] ?? null;
        $docker = $dockyard->isDockerAvailable();
        $operation = $this->busy || $this->askedForOperation ? $operations->state(OperationKey::project($this->slug)) : null;

        return view('livewire.projects.show.overview', [
            'project' => $project,
            'containers' => $this->inOrderOf($services, $this->containers($dockyard->status($project), $operation)),
            'services' => $services,
            'route' => $this->route($project->domain(), $project->webService ? $report->upstreamHost($project->slug, $project->webService->name) : null, $project->webService?->port),
            'url' => $dockyard->url($project),
            'thumbnail' => $thumbnail,
            'previewDescription' => $this->previewDescription($thumbnail, $dockyard->thumbnailInterval()),
            'capturing' => $capture->running,
            'captureError' => $this->captureError($capture),
            'certificate' => $certificate,
            'certificateExpiry' => $expiresAt !== null ? $localTime->date($expiresAt) : null,
            'dockerAvailable' => $docker,
            'lifecycle' => $docker,
            'working' => $this->busy || $operation?->running,
            'composeFile' => $report->file ? basename($report->file) : '—',
            'path' => PathMask::mask($project->path),
            'generated' => $dockyard->isGenerated($project),
            'evidence' => implode(', ', $dockyard->stack($project)->evidence) ?: '—',
            'poll' => $this->poll(),
        ]);
    }

    /**
     * Start, stop or restart $service in the background, as the buttons of
     * its row do. The name comes from the browser: one that has no row, so
     * no buttons either, launches nothing.
     */
    private function controlService(string $service, OperationLabel $label): void
    {
        $rows = $this->containers(app(Dockyard::class)->status($this->project()));

        if (in_array($service, array_column($rows, 'service'), true)) {
            $this->operateOnProject($label, OperationRequest::serviceCommand($this->slug, $service, $label), $service);
        }
    }

    /**
     * The containers as the table shows them, with the word that says their
     * state next to the dot. One that keeps restarting and a service the user
     * stopped by hand say so instead of Docker's status, and the latter keeps
     * its row when it has no container, to start it again from there.
     * `running` is what $operation is doing to the service, for its button.
     *
     * @return list<array{id: string, service: ?string, image: string, status: string, dot: string, word: string, running: ?string}>
     */
    private function containers(ContainerStatus $status, ?OperationState $operation = null): array
    {
        $running = fn (?string $service): ?string => $service !== null && $operation?->running && $operation->target === $service
            ? $this->serviceAction($operation->label)
            : null;

        $rows = array_map(function (array $container) use ($status, $running): array {
            [$state, $word] = match ($container['state']) {
                'running' => [State::Running, State::Running->word()],
                'restarting' => [State::Partial, __('Keeps restarting')],
                'paused' => [State::Partial, __('Paused')],
                default => [State::Stopped, State::Stopped->word()],
            };

            return [
                'id' => $container['id'],
                'service' => $container['service'],
                'image' => $container['image'],
                'status' => match (true) {
                    in_array($container['service'], $status->stoppedByUser, true) => __('Stopped by you'),
                    $container['state'] === 'restarting' => $word,
                    default => $container['status'],
                },
                'dot' => $state->value,
                'word' => $word,
                'running' => $running($container['service']),
            ];
        }, $status->containers);

        // Without any container the project is stopped, and the card says so.
        $withoutContainer = $rows === [] ? [] : array_diff($status->stoppedByUser, array_column($rows, 'service'));

        foreach ($withoutContainer as $service) {
            $rows[] = [
                'id' => $service,
                'service' => $service,
                'image' => '—',
                'status' => __('Stopped by you'),
                'dot' => State::Stopped->value,
                'word' => State::Stopped->word(),
                'running' => $running($service),
            ];
        }

        return $rows;
    }

    /**
     * $rows in the order of $services, those of the compose file, and then
     * the rest: Docker lists the newest container first, so the row of a
     * service would move each time it restarts.
     *
     * @template TRow of array{service: ?string}
     *
     * @param  list<string>  $services
     * @param  list<TRow>  $rows
     * @return list<TRow>
     */
    private function inOrderOf(array $services, array $rows): array
    {
        $positions = array_flip($services);

        return array_values(Arr::sort($rows, fn (array $row): int => $positions[$row['service'] ?? ''] ?? count($services)));
    }

    /**
     * The button of a service that launches $label, or null when it is an
     * operation of the whole project.
     */
    private function serviceAction(?OperationLabel $label): ?string
    {
        return match ($label) {
            OperationLabel::StartingService => 'start',
            OperationLabel::StoppingService => 'stop',
            OperationLabel::RestartingService => 'restart',
            default => null,
        };
    }

    /**
     * The route Caddy publishes: `shop.localhost → shop:80`, or that the
     * domain has no web service to reach.
     */
    private function route(string $domain, ?string $upstreamHost, ?int $port): string
    {
        if ($upstreamHost === null) {
            return __(':domain has no web service', ['domain' => $domain]);
        }

        return "{$domain} → {$upstreamHost}:{$port}";
    }

    /**
     * When the thumbnail was taken and how often it is renewed.
     *
     * @param  array{path: string, updated_at: int}|null  $thumbnail
     */
    private function previewDescription(?array $thumbnail, int $interval): string
    {
        if ($thumbnail === null) {
            return __('It is captured when the site answers.');
        }

        $captured = Carbon::createFromTimestamp($thumbnail['updated_at'])->diffForHumans();

        if ($interval > 0) {
            return __('Captured :time · renewed every :minutes min while it answers', ['time' => $captured, 'minutes' => $interval]);
        }

        return __('Captured :time', ['time' => $captured]);
    }

    /**
     * Why the last capture failed, shortened, or null if it did not.
     */
    private function captureError(OperationState $capture): ?string
    {
        if (! $capture->failed()) {
            return null;
        }

        return Str::limit(PathMask::mask($capture->message?->localized() ?? __('The capture failed.')), 160);
    }
}
