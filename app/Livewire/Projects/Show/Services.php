<?php

namespace App\Livewire\Projects\Show;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Support\ServiceChoice;
use App\Dockyard\Support\ServiceSource;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

/**
 * The Services tab: how Dockyard routes each service of the project and
 * where that comes from, with a dialog to change it without touching the
 * compose file (docs/diseno/patrones.md#servicios-de-un-proyecto).
 */
class Services extends Tab
{
    /** The service whose dialog is open. */
    #[Locked]
    public ?string $editing = null;

    public bool $configuring = false;

    public bool $web = false;

    public string $host = '';

    public ?int $port = null;

    public bool $vite = false;

    /**
     * Open the dialog of $service with what Dockyard does with it now.
     */
    public function edit(string $service, Dockyard $dockyard): void
    {
        $row = $this->row($service, $dockyard->services($this->project()));

        if ($row === null) {
            return;
        }

        $this->resetValidation();
        $this->fill([
            'editing' => $service,
            'web' => $row['is_web'],
            'host' => (string) $row['host'],
            'port' => $row['port'],
            'vite' => $row['is_vite'],
            'configuring' => true,
        ]);
    }

    /**
     * Check the choice here, so a refused one stays in the dialog with the
     * reason on its field, and save it in the background: publishing the
     * project reloads Caddy.
     */
    public function save(Dockyard $dockyard): void
    {
        $this->validate(['port' => ['nullable', 'integer', 'min:1', 'max:65535']], [], ['port' => __('port')]);
        $service = (string) $this->editing;
        $choice = new ServiceChoice($this->web, $this->host, $this->port, $this->vite);

        try {
            $choice = $dockyard->assertCanConfigureService($this->slug, $service, $choice);
        } catch (DockyardException $e) {
            $this->addError($this->host !== '' && ! $this->web ? 'host' : 'port', $e->localized());

            return;
        }

        $this->configuring = false;
        $this->operateOnProject(OperationLabel::SavingConfiguration, [
            'dockyard:service',
            ...($choice->web ? ['--web'] : []),
            '--host='.($choice->host ?? ''),
            ...($choice->port !== null ? ["--port={$choice->port}"] : []),
            $choice->vite ? '--vite' : '--no-vite',
            '--',
            'set',
            $service,
            $this->slug,
        ]);
    }

    /**
     * Let the compose file decide again how $service is routed: what the
     * user chose is forgotten, also for a service the compose file no
     * longer has.
     */
    public function useCompose(string $service): void
    {
        $this->configuring = false;
        $this->operateOnProject(OperationLabel::SavingConfiguration, ['dockyard:service', '--', 'reset', $service, $this->slug]);
    }

    /**
     * Publish host port $port of $service on $to instead, or stop publishing
     * it with null; $to equal to $port undoes the choice. It only writes the
     * registry, so it runs here: the override changes when the project
     * starts again.
     */
    public function publishPort(string $service, int $port, ?int $to, Dockyard $dockyard): void
    {
        $this->attempt(fn () => $dockyard->choosePublishedPort($this->slug, $service, $port, $to));
    }

    public function render(Dockyard $dockyard): View
    {
        $project = $this->project();
        $rows = array_map(fn (array $row) => [...$row, 'source' => $this->source($row['source'])], $dockyard->services($project));

        return view('livewire.projects.show.services', [
            'project' => $project,
            'rows' => $rows,
            'hostPorts' => $dockyard->hostPorts($project),
            'editingRow' => $this->editing !== null ? $this->row($this->editing, $rows) : null,
            'poll' => $this->poll(),
        ]);
    }

    /**
     * The badge of where a service's settings come from.
     *
     * @return array{label: string, tone: string, user: bool}
     */
    private function source(ServiceSource $source): array
    {
        return match ($source) {
            ServiceSource::User => ['label' => __('Yours'), 'tone' => 'accent', 'user' => true],
            ServiceSource::Label => ['label' => __('Label'), 'tone' => 'info', 'user' => false],
            ServiceSource::Detected => ['label' => __('Detected'), 'tone' => 'neutral', 'user' => false],
        };
    }

    /**
     * The row of $service among $rows.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>|null
     */
    private function row(string $service, array $rows): ?array
    {
        foreach ($rows as $row) {
            if ($row['name'] === $service && $row['in_compose']) {
                return $row;
            }
        }

        return null;
    }
}
