<?php

namespace App\Livewire\Addons\Manage;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\OperationRequest;
use App\Livewire\Addons\Index;
use App\Livewire\Addons\OpenInClient;
use App\Models\AddonDatabase;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * The Databases section, only in the database add-ons: the databases
 * Dockyard knows of, with the user of each one, and the administrator.
 * Creating and removing one needs the add-on running and is an operation of
 * it. The browser only names a database: what it names is looked up in the
 * registry, and its credentials are drawn, never kept in the component.
 */
class Databases extends Section
{
    /** The name of the database client chosen in Settings; null when it does not open add-ons of this type. */
    #[Locked]
    public ?string $client = null;

    public bool $creating = false;

    public string $newDatabase = '';

    public string $newUsername = '';

    /** The database whose dialog is open, by name: its connection or its removal. */
    #[Locked]
    public ?string $selected = null;

    public bool $showingConnection = false;

    public bool $confirmingRemove = false;

    /**
     * Open the dialog that creates a database, empty.
     */
    public function startCreating(): void
    {
        $this->resetValidation();
        $this->reset('newDatabase', 'newUsername');
        $this->creating = true;
    }

    /**
     * Check here what the server is not needed for, so a refused value stays
     * in the dialog with the reason on its field, and create the database in
     * the background. With no user it is the add-on's own; a new one gets a
     * random password, because an operation cannot be given one.
     */
    public function create(Dockyard $dockyard): void
    {
        $this->resetValidation();

        // The dialog says why.
        if ($this->blocker($dockyard) !== null) {
            return;
        }

        $username = $this->newUsername === '' ? null : $this->newUsername;

        // The database first and on its own, to know which field is refused.
        if (! $this->accepts('newDatabase', fn () => $dockyard->assertCanCreateAddonDatabase($this->addon, $this->newDatabase))
            || ! $this->accepts('newUsername', fn () => $dockyard->assertCanCreateAddonDatabase($this->addon, $this->newDatabase, $username))) {
            return;
        }

        $this->creating = false;
        $this->operateOnDatabase(OperationLabel::CreatingDatabase, $this->newDatabase, $username);
    }

    public function showConnection(string $database, Dockyard $dockyard): void
    {
        if ($this->find($dockyard->addonDatabases($this->addon()), $database) !== null) {
            $this->selected = $database;
            $this->showingConnection = true;
        }
    }

    public function confirmRemove(string $database, Dockyard $dockyard): void
    {
        if ($this->attempt(fn () => $dockyard->assertCanRemoveAddonDatabase($this->addon, $database)) !== null) {
            $this->selected = $database;
            $this->confirmingRemove = true;
        }
    }

    /**
     * Delete the database that was waiting for the confirmation, with its
     * data, in the background.
     */
    public function remove(Dockyard $dockyard): void
    {
        $this->confirmingRemove = false;
        $database = (string) $this->selected;
        $blocker = $this->blocker($dockyard);

        if ($blocker !== null) {
            $this->notify($blocker, 'warning');

            return;
        }

        if ($this->attempt(fn () => $dockyard->assertCanRemoveAddonDatabase($this->addon, $database)) !== null) {
            $this->operateOnDatabase(OperationLabel::RemovingDatabase, $database);
        }
    }

    public function render(Dockyard $dockyard): View
    {
        $addon = $this->addon();
        $databases = $dockyard->addonDatabases($addon);
        $selected = $this->find($databases, $this->selected);
        $administrator = $dockyard->addonAdministrator($addon);

        return view('livewire.addons.manage.databases', [
            'model' => $addon,
            'databases' => $databases,
            'selectedDatabase' => $selected,
            'removeDescription' => $selected !== null && $this->confirmingRemove ? $this->removeDescription($dockyard, $selected) : null,
            'blocker' => $this->blocker($dockyard),
            'running' => $dockyard->addonStatus($addon)->state->isRunning(),
            'administrator' => $administrator,
            'administratorIsAddonUser' => $administrator?->username === $addon->credentials['username'],
            'administratorUrl' => $administrator === null ? null : $dockyard->addonConnectionFromMac($addon, $administrator)->url,
            'openInClient' => OpenInClient::OPEN,
            'poll' => $this->poll(),
        ]);
    }

    /**
     * Why no database can be created or removed now, or null when it can.
     */
    private function blocker(Dockyard $dockyard): ?string
    {
        $status = $dockyard->addonStatus($this->addon());

        return match (true) {
            ! $dockyard->isDockerAvailable() => __('Docker is not responding. Start it to create, open or delete databases.'),
            $this->busy => __('You can create and delete databases when the operation in progress finishes.'),
            $status->restarting > 0 => __(':name keeps restarting: its logs say why.', ['name' => $this->addon()->name]),
            ! $status->state->isRunning() => __('Start :name to create, open or delete its databases.', ['name' => $this->addon()->name]),
            default => null,
        };
    }

    /**
     * Run $check, and show what it refuses under $field.
     *
     * @param  callable(): void  $check
     */
    private function accepts(string $field, callable $check): bool
    {
        try {
            $check();

            return true;
        } catch (DockyardException $e) {
            $this->addError($field, $e->localized());

            return false;
        }
    }

    private function operateOnDatabase(OperationLabel $label, string $database, ?string $username = null): void
    {
        $this->operate(OperationKey::addon($this->addon), $label, OperationRequest::databaseCommand($this->addon, $database, $label, $username), target: $database);
        $this->dispatch(Index::CHANGED);
    }

    /**
     * The database with exactly that name: a loose comparison takes `010`
     * for `10`.
     *
     * @param  Collection<int, AddonDatabase>  $databases
     */
    private function find(Collection $databases, ?string $name): ?AddonDatabase
    {
        return $databases->firstWhere('name', '===', $name);
    }

    private function removeDescription(Dockyard $dockyard, AddonDatabase $database): string
    {
        return $dockyard->removesAddonDatabaseUser($database)
            ? __('It is deleted with all its data, and so is its user :user, which no other database uses. It cannot be undone.', ['user' => $database->username])
            : __('It is deleted with all its data. Its user :user is kept. It cannot be undone.', ['user' => $database->username]);
    }
}
