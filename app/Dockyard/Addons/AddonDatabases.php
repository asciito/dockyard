<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Message;
use App\Models\Addon;
use App\Models\AddonDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PDOException;
use SensitiveParameter;
use Throwable;

/**
 * Creates and removes databases inside a database add-on, each with a user
 * that has every right on it, and keeps what it created in the registry.
 * What it did not create is never changed nor removed.
 */
final class AddonDatabases
{
    public function __construct(
        private readonly AddonRules $rules,
        private readonly DatabaseServer $server,
    ) {}

    /**
     * The databases of the add-on Dockyard knows of: the one it starts with
     * (AddonDatabase::isInitial()) and the ones created here, by name. It
     * reads the registry, so the add-on does not have to run. None when the
     * add-on is not a database. Look one up with `===`: a collection compares
     * loosely, and takes `010` for `10`.
     *
     * @return Collection<int, AddonDatabase>
     */
    public function all(Addon $addon): Collection
    {
        if (! $addon->type->isDatabase()) {
            return collect();
        }

        $initial = $addon->databases()->make(['name' => $addon->credentials['database'], 'username' => $addon->credentials['username']]);

        return $addon->databases()->get()->toBase()->reject->isInitial()->prepend($initial)->values();
    }

    /**
     * Refuse what create() would refuse without asking the server.
     *
     * @throws DockyardException
     */
    public function assertCanCreate(string $key, string $database, ?string $username = null, #[SensitiveParameter] ?string $password = null): void
    {
        $addon = $this->databaseAddon($key);
        $this->rules->assertValidDatabase($addon->type, $database);

        if ($this->all($addon)->contains('name', '===', $database)) {
            throw self::databaseExists($addon, $database);
        }

        if ($username !== null) {
            $this->rules->assertValidDatabaseUser($addon->type, $username);
        }

        if ($password === null) {
            return;
        }

        $this->rules->assertValidPassword($password);
        $username ??= $addon->credentials['username'];

        if ($this->knownPassword($addon, $username) !== null) {
            throw new DockyardException('The user [:user] of :name already has a password. Leave the new one out.', ['user' => $username, 'name' => $addon->name]);
        }
    }

    /**
     * Create the database, and give $username every right on it: the
     * add-on's own user when null, another one Dockyard created before, or a
     * new one, with $password or a random one. When a step fails, what this
     * call created is removed again.
     *
     * @throws DockyardException when the add-on does not run, the database exists, or the user exists and Dockyard does not know it
     */
    public function create(string $key, string $database, ?string $username = null, #[SensitiveParameter] ?string $password = null): AddonDatabase
    {
        $this->assertCanCreate($key, $database, $username, $password);

        $addon = $this->databaseAddon($key);
        $username ??= $addon->credentials['username'];
        $isAddonUser = $username === $addon->credentials['username'];
        $knownPassword = $this->knownPassword($addon, $username);
        $login = new DatabaseLogin($database, $username, $knownPassword ?? $password ?? Str::password(24, symbols: false));

        $this->server->assertRunning($addon);

        if ($this->server->hasDatabase($addon, $database)) {
            throw self::databaseExists($addon, $database);
        }

        $userExists = $this->server->hasUser($addon, $username);

        if ($userExists && $knownPassword === null) {
            throw new DockyardException('The user [:user] already exists in :name and Dockyard did not create it. Choose another one.', ['user' => $username, 'name' => $addon->name]);
        }

        if (! $userExists && $isAddonUser) {
            throw DatabaseServer::unknownCredentials($addon);
        }

        return $this->createStepByStep($addon, $login, createsUser: ! $userExists, storedPassword: $isAddonUser ? null : $login->password);
    }

    /**
     * The database $database of the add-on, when remove() can remove it.
     *
     * @throws DockyardException when Dockyard did not create it, or it is the one the add-on starts with
     */
    public function assertCanRemove(string $key, string $database): AddonDatabase
    {
        $addon = $this->databaseAddon($key);
        $found = $this->all($addon)->firstWhere('name', '===', $database)
            ?? throw new DockyardException('Dockyard did not create a database named [:database] in :name.', ['database' => $database, 'name' => $addon->name]);

        if ($found->isInitial()) {
            throw new DockyardException('[:database] is the database :name starts with: it only goes with the data of the whole add-on.', ['database' => $database, 'name' => $addon->name]);
        }

        return $found;
    }

    /**
     * Delete the database with its data and, when Dockyard created its user
     * and no other database uses it, the user. What is already gone does
     * not matter, so a removal that failed halfway can be repeated.
     *
     * @throws DockyardException
     */
    public function remove(string $key, string $database): void
    {
        $removed = $this->assertCanRemove($key, $database);
        $addon = $removed->addon;

        $this->server->assertRunning($addon);
        $this->server->dropDatabase($addon, $database);

        try {
            if ($this->removesUser($removed)) {
                $this->server->dropUser($addon, $removed->username);
            } else {
                $this->server->takeRights($addon, $database, $removed->username);
            }
        } catch (DockyardException $e) {
            throw new DockyardException("The database [:database] was removed, but its user [:user] or its rights remain. Remove it again to finish.\n:reason", ['database' => $database, 'user' => $removed->username, 'reason' => $e->reason]);
        }

        $removed->delete();
    }

    /**
     * Whether removing the database leaves its user, which Dockyard created,
     * without any.
     */
    public function removesUser(AddonDatabase $database): bool
    {
        return $database->password !== null
            && $this->all($database->addon)->where('username', '===', $database->username)->count() === 1;
    }

    /**
     * Create the user when it is missing, then the database and the rights,
     * and save it with $storedPassword. Each thing created goes into $undo
     * once it is there, so a failure never removes what was not made here.
     */
    private function createStepByStep(Addon $addon, DatabaseLogin $login, bool $createsUser, #[SensitiveParameter] ?string $storedPassword): AddonDatabase
    {
        $undo = [];

        try {
            if ($createsUser) {
                $this->server->createUser($addon, $login);
                $undo[] = [new Message('the user [:user]', ['user' => $login->username]), fn () => $this->server->dropUser($addon, $login->username)];
            }

            $this->server->createDatabase($addon, $login);
            $undo[] = [new Message('the database [:database]', ['database' => $login->database]), fn () => $this->server->dropDatabase($addon, $login->database)];

            $this->server->giveRights($addon, $login);
            $undo[] = [
                new Message('the rights of [:user] on [:database]', ['user' => $login->username, 'database' => $login->database]),
                fn () => $this->server->takeRights($addon, $login->database, $login->username),
            ];

            return $this->save($addon, $login, $storedPassword);
        } catch (DockyardException $e) {
            $remains = self::undo($undo);

            throw $remains === [] ? $e : new DockyardException("Something failed and Dockyard could not undo it all. This remains in :name:\n:remains\n:reason", ['name' => $addon->name, 'remains' => $remains, 'reason' => $e->reason]);
        }
    }

    /**
     * The database's own words are kept out of the error: Laravel adds the
     * values of the query to them, and one is the password.
     */
    private function save(Addon $addon, DatabaseLogin $login, #[SensitiveParameter] ?string $storedPassword): AddonDatabase
    {
        try {
            return $addon->databases()->create(['name' => $login->database, 'username' => $login->username, 'password' => $storedPassword]);
        } catch (PDOException $e) {
            throw DockyardException::commandFailed('Dockyard could not register the database [:database]', DockyardDatabase::reason($e), ['database' => $login->database]);
        }
    }

    /**
     * Undo the steps, the last one first, and return what could not be.
     *
     * @param  list<array{Message, callable(): void}>  $steps
     * @return list<Message>
     */
    private static function undo(array $steps): array
    {
        $remains = [];

        foreach (array_reverse($steps) as [$what, $remove]) {
            try {
                $remove();
            } catch (Throwable $e) {
                report($e);
                $remains[] = $what;
            }
        }

        return $remains;
    }

    /**
     * The password of a user Dockyard knows: the add-on's own, or one it
     * created for another database. Null for any other.
     */
    private function knownPassword(Addon $addon, string $username): ?string
    {
        if ($username === $addon->credentials['username']) {
            return $addon->credentials['password'];
        }

        return $addon->databases()->where('username', $username)->whereNotNull('password')->first()?->password;
    }

    private function databaseAddon(string $key): Addon
    {
        $addon = Addon::findByKeyOrFail($key);

        if (! $addon->type->isDatabase()) {
            throw new DockyardException(':name is not a database: only MySQL, MariaDB and PostgreSQL add-ons have databases.', ['name' => $addon->name]);
        }

        return $addon;
    }

    private static function databaseExists(Addon $addon, string $database): DockyardException
    {
        return new DockyardException('The database [:database] already exists in :name. Choose another name.', ['database' => $database, 'name' => $addon->name]);
    }
}
