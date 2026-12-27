<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ConfirmsDestructiveActions;
use App\Console\Summary;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Models\Addon;
use App\Models\AddonDatabase;

use function Laravel\Prompts\password;

/**
 * The databases inside the database add-ons: `list` (of one add-on, or of
 * all), `create` and `remove`, with the aliases `ls`, `add` and `rm`.
 * Creating and removing need the add-on running and hold it like its other
 * operations; removing deletes data and asks first. No password is printed:
 * `addon show` does. Nor is one taken as an option, where the process list
 * and the shell's history would show it: `--password` asks for it.
 */
class DatabaseCommand extends DockyardCommand
{
    use ConfirmsDestructiveActions;

    protected $signature = 'dockyard:db
        {action=list : list, create or remove}
        {addon? : Add-on name; without one, list shows every add-on}
        {database? : Database to create or remove}
        {--user= : With create, the user that gets every right on it, created if it is new (defaults to the add-on\'s user)}
        {--password : With create, ask for the password of a new user instead of generating one}
        {--force : With remove, do not ask before deleting the data}
        {--json : With list, print JSON}';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Manage the databases of the MySQL, MariaDB and PostgreSQL add-ons';

    public function handle(Dockyard $dockyard): int
    {
        return $this->dispatchAction([
            'list|ls' => ['Databases listed', fn () => $this->list($dockyard)],
            'create|add' => ['Database created', fn () => $this->create($dockyard)],
            'remove|rm' => ['Database removed', fn () => $this->remove($dockyard)],
        ]);
    }

    private function list(Dockyard $dockyard): void
    {
        $name = $this->argument('addon');
        $addons = $name === null ? $dockyard->addons()->values() : collect([$this->findAddon($name)]);

        $rows = $addons->flatMap(fn (Addon $addon) => $dockyard->addonDatabases($addon)->map(fn (AddonDatabase $database) => [
            'addon' => $addon->name,
            'database' => $database->name,
            'username' => $database->username,
            'initial' => $database->isInitial(),
        ]))->values();

        if ($this->wantsJson()) {
            $this->json($rows);

            return;
        }

        if ($rows->isEmpty()) {
            $this->components->info($name === null ? 'No database add-ons yet. Create one with `dockyard addon create <type>`.' : "{$name} is not a database.");

            return;
        }

        $this->table(['Add-on', 'Database', 'User', ''], $rows->map(fn (array $row) => [
            $row['addon'], $row['database'], $row['username'], $row['initial'] ? 'created with the add-on' : '',
        ]));
    }

    private function create(Dockyard $dockyard): string
    {
        [$addon, $database] = $this->target();
        $user = $this->option('user');

        $dockyard->assertCanCreateAddonDatabase($addon->key, $database, $user);
        $password = $this->option('password') ? $this->askForPassword() : null;

        $this->hold(OperationKey::addon($addon->key), $addon->name);
        $created = $dockyard->createAddonDatabase($addon->key, $database, $user, $password);
        $this->components->info("Created {$created->name} in {$addon->name} for the user {$created->username}. See how to connect with `dockyard addon show {$addon->name}`.");

        return "{$created->name} created in {$addon->name}";
    }

    private function remove(Dockyard $dockyard): string|Summary
    {
        [$addon, $name] = $this->target();
        $database = $dockyard->assertCanRemoveAddonDatabase($addon->key, $name);
        $user = $dockyard->removesAddonDatabaseUser($database) ? ", and its user {$database->username}" : '';

        if (! $this->confirmDestructive("Removing {$name} from {$addon->name} deletes all its data{$user}.", "Delete the database {$name}?")) {
            return $this->nothingWas('deleted');
        }

        $this->hold(OperationKey::addon($addon->key), $addon->name);
        $dockyard->removeAddonDatabase($addon->key, $name);
        $this->components->info("{$name} removed from {$addon->name}, with its data{$user}.");

        return "{$name} removed from {$addon->name}";
    }

    /**
     * The add-on and the name of the database the command was given.
     *
     * @return array{Addon, string}
     */
    private function target(): array
    {
        $addon = $this->argument('addon');
        $database = $this->argument('database');

        if ($addon === null || $database === null) {
            throw new DockyardException('Name the add-on and the database: `dockyard db :action <add-on> <database>`.', ['action' => (string) $this->argument('action')]);
        }

        return [$this->findAddon($addon), $database];
    }

    /**
     * @throws DockyardException when there is no terminal to ask in
     */
    private function askForPassword(): string
    {
        if ($this->launchedByTheApp() || ! $this->hasTerminal()) {
            throw new DockyardException('--password asks for the password in a terminal, and there is none. Leave it out to get a random one.');
        }

        return password('Password for the new user', required: true);
    }
}
