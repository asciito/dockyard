<?php

namespace App\Livewire\Addons;

use App\Dockyard\Dockyard;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Models\Addon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The side panel of an add-on: its state, its actions and its sections.
 * Connection, Databases and Settings are components of their own
 * (Manage\Connection, Manage\Databases, Manage\Settings), mounted only while
 * on screen; the logs section is the panel's, which follows the log of a
 * running operation. The page mounts the panel for the add-on in the address
 * (`?addon=`) and drops it once it closes.
 */
class Manage extends Component
{
    use InteractsWithDesktop;

    /**
     * The sections of the panel, by the name in the address (`?panel=`). An
     * unknown one, or the databases of an add-on that has none, shows the
     * first.
     */
    public const SECTIONS = ['connection', 'databases', 'settings', 'logs'];

    /** Sent when the panel closes or its add-on is gone, for the page to drop it. */
    public const CLOSED = 'addon-panel-closed';

    /** The add-on's key. */
    #[Locked]
    public string $addon;

    /**
     * The database client chosen in Settings, read once when the panel opens
     * so the polls do not read the settings (interfaz.md, «Cuánto
     * cuesta un render»).
     */
    #[Locked]
    public string $databaseClient = '';

    public bool $open = true;

    #[Url(except: 'connection')]
    public string $panel = 'connection';

    /** Whether removing the add-on also deletes its data. */
    public bool $purge = false;

    public bool $confirmingRemove = false;

    /** Whether the dialog that cancels the add-on's running operation is open. */
    public bool $confirmingCancel = false;

    /** The add-on, read once per request; null once it is gone. */
    private ?Addon $current = null;

    public function mount(Dockyard $dockyard): void
    {
        $this->current = $dockyard->addon($this->addon);
        abort_if($this->current === null, 404);

        $this->databaseClient = $dockyard->databaseClient()->value;
        $this->updatedPanel();
    }

    /**
     * On every request after the first: once the add-on is gone (removed
     * here, in another window or from the CLI), the panel closes.
     */
    public function hydrate(Dockyard $dockyard): void
    {
        $this->current = $dockyard->addon($this->addon);

        if ($this->current === null) {
            $this->skipRender();
            $this->dispatch(self::CLOSED);
        }
    }

    /**
     * A section changed the add-on or started an operation: show it here.
     */
    #[On(Index::CHANGED)]
    public function showChange(): void {}

    public function updatedOpen(bool $open): void
    {
        if (! $open) {
            $this->close();
        }
    }

    public function updatedPanel(): void
    {
        $exists = in_array($this->panel, self::SECTIONS, true)
            && ($this->panel !== 'databases' || $this->current?->type->isDatabase());

        $this->panel = $exists ? $this->panel : 'connection';
    }

    public function start(): void
    {
        $this->control(OperationLabel::Starting);
    }

    public function stop(): void
    {
        $this->control(OperationLabel::Stopping);
    }

    public function restart(): void
    {
        $this->control(OperationLabel::Restarting);
    }

    /**
     * Cancel the add-on's running operation, after the confirmation.
     */
    public function cancelOperation(): void
    {
        $this->confirmingCancel = false;
        $addon = $this->current;

        if ($addon !== null) {
            $this->cancelRunning(OperationKey::addon($this->addon), fn () => $addon->name);
        }
    }

    /**
     * Remove the add-on in the background, with its data when $purge:
     * stopping its containers can take a while. The panel closes and the
     * card stays, «Eliminando…», until it is gone.
     */
    public function remove(): void
    {
        $this->confirmingRemove = false;
        $this->control(OperationLabel::Removing, $this->purge ? ['--purge'] : []);
        $this->open = false;
        $this->close();
    }

    public function render(Dockyard $dockyard, Operations $operations): View
    {
        /** @var Addon $addon hydrate() skips the render once it is gone */
        $addon = $this->current;
        $client = DatabaseClient::from($this->databaseClient);
        $status = $dockyard->addonStatus($addon);
        $operation = $operations->state(OperationKey::addon($addon->key));
        $docker = $dockyard->isDockerAvailable();

        return view('livewire.addons.manage', [
            'model' => $addon,
            'state' => $status->state,
            'note' => $operation->running ? null : $status->addonNote(),
            'operation' => $operation,
            'busy' => $operation->running,
            'failure' => $operation->failure(),
            'lifecycle' => $docker && ! $operation->running,
            'client' => $client->opens($addon->type) ? $client->label() : null,
            'clientHint' => match (true) {
                $status->state->isRunning() => __('Open the connection in :client', ['client' => $client->label()]),
                $status->restarting > 0 => __(':name keeps restarting: its logs say why.', ['name' => $addon->name]),
                default => __('Start the add-on to connect'),
            },
            'console' => $dockyard->addonWebUrl($addon) !== null ? __($addon->type->portLabels()['web']) : null,
            'operationLog' => $this->panel === 'logs' ? $operations->log(OperationKey::addon($addon->key), 200) : '',
            'poll' => $this->pollInterval($operation->running ? '2s' : '8s', followsLog: $operation->running && $this->panel === 'logs'),
            'openInClient' => OpenInClient::OPEN,
        ]);
    }

    /**
     * Start, stop, restart or remove the add-on in the background.
     *
     * @param  list<string>  $options
     */
    private function control(OperationLabel $label, array $options = []): void
    {
        if ($this->current === null) {
            return;
        }

        $this->controlAddon($this->addon, $label, $options);
        $this->dispatch(Index::CHANGED);
    }

    /**
     * Leave the first section in the address and let the page drop the panel.
     */
    private function close(): void
    {
        $this->panel = 'connection';
        $this->dispatch(self::CLOSED);
    }
}
