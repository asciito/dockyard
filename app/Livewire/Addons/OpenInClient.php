<?php

namespace App\Livewire\Addons;

use App\Dockyard\Dockyard;
use App\Dockyard\Host\DatabaseClient;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Models\Addon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Native\Desktop\Facades\Alert;

/**
 * Opens an add-on in the database client chosen in Settings, from its card
 * or its panel. It asks first
 * (patrones.md#confirmar-lo-que-se-acepta-a-sabiendas) and, when the client
 * is missing, offers its download page: with native dialogs in the app,
 * and with modals in a regular browser.
 */
class OpenInClient extends Component
{
    use InteractsWithDesktop;

    /** Asks to open the add-on whose key it carries. */
    public const OPEN = 'open-in-client';

    /** The add-on waiting for the confirmation, by key (outside the app). */
    #[Locked]
    public ?string $pending = null;

    public bool $confirming = false;

    /** Whether the dialog that says the client is missing is open (outside the app). */
    public bool $missing = false;

    /**
     * The database client chosen in Settings, read when asked to open an
     * add-on: closed, the dialogs read nothing on each render.
     */
    #[Locked]
    public string $client = DatabaseClient::DEFAULT->value;

    #[On(self::OPEN)]
    public function ask(string $key, Dockyard $dockyard): void
    {
        $addon = $dockyard->addon($key);
        $this->client = $dockyard->databaseClient()->value;
        $client = $this->client()->label();

        if ($addon === null || ! $this->client()->opens($addon->type)) {
            return;
        }

        if (! $this->runningInNativeApp()) {
            $this->pending = $addon->key;
            $this->confirming = true;

            return;
        }

        $choice = Alert::new()
            ->type('question')
            ->title(__('Open in :client', ['client' => $client]))
            ->detail($this->description($addon, $client))
            ->buttons([__('Open'), __('Cancel')])
            ->defaultId(0)
            ->cancelId(1)
            ->show(__('Open :name in :client?', ['name' => $addon->name, 'client' => $client]));

        if ($choice === 0) {
            $this->connect($dockyard, $addon);
        }
    }

    /**
     * Open the add-on that was waiting for the confirmation.
     */
    public function open(Dockyard $dockyard): void
    {
        $addon = $this->pending !== null ? $dockyard->addon($this->pending) : null;
        $this->pending = null;
        $this->confirming = false;

        if ($addon !== null) {
            $this->connect($dockyard, $addon);
        }
    }

    public function download(): void
    {
        $this->openWebsite($this->client()->downloadUrl());
    }

    public function render(Dockyard $dockyard): View
    {
        $addon = $this->pending !== null ? $dockyard->addon($this->pending) : null;
        $client = $this->client()->label();

        return view('livewire.addons.open-in-client', [
            'clientName' => $client,
            'title' => $addon !== null
                ? __('Open :name in :client?', ['name' => $addon->name, 'client' => $client])
                : __('Open in :client', ['client' => $client]),
            'description' => $addon !== null ? $this->description($addon, $client) : null,
        ]);
    }

    /**
     * Open the add-on in the client; when it is missing, offer its download
     * page.
     */
    private function connect(Dockyard $dockyard, Addon $addon): void
    {
        if ($this->attempt(fn () => $dockyard->openInDatabaseClient($addon)) !== false) {
            return;
        }

        if (! $this->runningInNativeApp()) {
            $this->missing = true;

            return;
        }

        $client = $this->client()->label();

        $choice = Alert::new()
            ->type('error')
            ->title(__(':client is not installed', ['client' => $client]))
            ->detail(__('Dockyard opens the connection of :name in :client. Download it from its official site, or choose another client in Settings.', ['name' => $addon->name, 'client' => $client]))
            ->buttons([__('Download :client', ['client' => $client]), __('Cancel')])
            ->defaultId(0)
            ->cancelId(1)
            ->show(__(':client was not found', ['client' => $client]));

        if ($choice === 0) {
            $this->download();
        }
    }

    private function client(): DatabaseClient
    {
        return DatabaseClient::from($this->client);
    }

    private function description(Addon $addon, string $client): string
    {
        return __(':client will connect to :type at 127.0.0.1::port with the credentials of :name.', [
            'client' => $client,
            'type' => $addon->type->label(),
            'port' => (string) $addon->mainPort(),
            'name' => $addon->name,
        ]);
    }
}
