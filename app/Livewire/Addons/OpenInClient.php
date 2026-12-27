<?php

namespace App\Livewire\Addons;

use App\Dockyard\Addons\DatabaseLogin;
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
 * or its panel: with its own credentials, as the user of one of its
 * databases or as its administrator. The browser only says which; the
 * credentials are looked up here. It asks first
 * (patrones.md#confirmar-lo-que-se-acepta-a-sabiendas) and, when the client
 * is missing, offers its download page: with native dialogs in the app,
 * and with modals in a regular browser.
 */
class OpenInClient extends Component
{
    use InteractsWithDesktop;

    /** Asks to open the add-on whose `key` it carries, and optionally a `database` of it, by name, or as its `administrator`. */
    public const OPEN = 'open-in-client';

    /** The add-on waiting for the confirmation, by key (outside the app). */
    #[Locked]
    public ?string $pending = null;

    /** The database of $pending to open, by name; null for the add-on's own credentials. */
    #[Locked]
    public ?string $pendingDatabase = null;

    /** Whether $pending opens as its administrator. */
    #[Locked]
    public bool $pendingAdministrator = false;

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
    public function ask(string $key, Dockyard $dockyard, ?string $database = null, bool $administrator = false): void
    {
        [$addon, $login] = $this->target($dockyard, $key, $database, $administrator);
        $this->client = $dockyard->databaseClient()->value;
        $client = $this->client()->label();

        if ($addon === null || ! $this->client()->opens($addon->type)) {
            return;
        }

        if (! $this->runningInNativeApp()) {
            $this->pending = $addon->key;
            $this->pendingDatabase = $database;
            $this->pendingAdministrator = $administrator;
            $this->confirming = true;

            return;
        }

        $choice = Alert::new()
            ->type('question')
            ->title(__('Open in :client', ['client' => $client]))
            ->detail($this->description($addon, $client, $login))
            ->buttons([__('Open'), __('Cancel')])
            ->defaultId(0)
            ->cancelId(1)
            ->show($this->question($addon, $client, $login));

        if ($choice === 0) {
            $this->connect($dockyard, $addon, $login);
        }
    }

    /**
     * Open the add-on that was waiting for the confirmation.
     */
    public function open(Dockyard $dockyard): void
    {
        [$addon, $login] = $this->target($dockyard, $this->pending, $this->pendingDatabase, $this->pendingAdministrator);
        $this->reset('pending', 'pendingDatabase', 'pendingAdministrator', 'confirming');

        if ($addon !== null) {
            $this->connect($dockyard, $addon, $login);
        }
    }

    public function download(): void
    {
        $this->openWebsite($this->client()->downloadUrl());
    }

    public function render(Dockyard $dockyard): View
    {
        [$addon, $login] = $this->target($dockyard, $this->pending, $this->pendingDatabase, $this->pendingAdministrator);
        $client = $this->client()->label();

        return view('livewire.addons.open-in-client', [
            'clientName' => $client,
            'title' => $addon !== null
                ? $this->question($addon, $client, $login)
                : __('Open in :client', ['client' => $client]),
            'description' => $addon !== null ? $this->description($addon, $client, $login) : null,
        ]);
    }

    /**
     * The add-on to open and the credentials to open it with, null for its
     * own. No add-on either when it does not have the database or the
     * administrator asked for: it never opens with other credentials instead.
     *
     * @return array{?Addon, ?DatabaseLogin}
     */
    private function target(Dockyard $dockyard, ?string $key, ?string $database, bool $administrator): array
    {
        $addon = $key !== null ? $dockyard->addon($key) : null;

        if ($addon === null || ($database === null && ! $administrator)) {
            return [$addon, null];
        }

        $login = $administrator
            ? $dockyard->addonAdministrator($addon)
            : $dockyard->addonDatabases($addon)->firstWhere('name', '===', $database)?->login();

        return $login !== null ? [$addon, $login] : [null, null];
    }

    /**
     * Open the add-on in the client; when it is missing, offer its download
     * page.
     */
    private function connect(Dockyard $dockyard, Addon $addon, ?DatabaseLogin $login): void
    {
        if ($this->attempt(fn () => $dockyard->openInDatabaseClient($addon, $login)) !== false) {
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

    private function question(Addon $addon, string $client, ?DatabaseLogin $login): string
    {
        return $login === null
            ? __('Open :name in :client?', ['name' => $addon->name, 'client' => $client])
            : __('Open :name in :client as :user?', ['name' => $addon->name, 'client' => $client, 'user' => $login->username]);
    }

    private function description(Addon $addon, string $client, ?DatabaseLogin $login): string
    {
        $server = [
            'client' => $client,
            'type' => $addon->type->label(),
            'port' => (string) $addon->mainPort(),
        ];

        return $login === null
            ? __(':client will connect to :type at 127.0.0.1::port with the credentials of :name.', [...$server, 'name' => $addon->name])
            : __(':client will connect to the database :database of :type at 127.0.0.1::port with the credentials of :user.', [...$server, 'database' => $login->database, 'user' => $login->username]);
    }
}
