<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Message;
use App\Models\Addon;
use Illuminate\Contracts\Process\ProcessResult;
use SensitiveParameter;

/**
 * The server of a database add-on, spoken to in its own SQL by its own
 * client, inside its container and as its administrator. The password and
 * the statements, which can carry another one, go in through the client's
 * input: an argument would show them in the process list, and Docker's
 * errors would repeat them.
 */
final class DatabaseServer
{
    private const TIMEOUT = 60;

    /**
     * The client of each engine, for `sh -c` with the user as $1. The first
     * line of the input is the password and the rest, the statements. They
     * connect over TCP because, while the image prepares empty data, its
     * temporary server only answers on the socket: there the administrator
     * does not exist yet.
     */
    private const MYSQL = 'IFS= read -r MYSQL_PWD; export MYSQL_PWD; exec mysql --host=127.0.0.1 --user="$1" --batch --skip-column-names';

    private const MARIADB = 'IFS= read -r MYSQL_PWD; export MYSQL_PWD; exec mariadb --host=127.0.0.1 --user="$1" --batch --skip-column-names';

    private const POSTGRES = 'IFS= read -r PGPASSWORD; export PGPASSWORD; exec psql --host=127.0.0.1 --username="$1" --dbname=postgres --no-password --no-psqlrc --quiet --tuples-only --no-align --set=ON_ERROR_STOP=1';

    public function __construct(
        private readonly Docker $docker,
        private readonly AddonCompose $compose,
    ) {}

    /**
     * @throws DockyardException when Docker does not answer or the add-on's container does not run
     */
    public function assertRunning(Addon $addon): void
    {
        $this->docker->ensureAvailable();
        // What Docker said earlier in this process can be from before it started.
        $this->docker->forgetCache();

        $isRunning = array_any(
            $this->docker->statusOf($addon->composeProjectName())->containers,
            fn (array $container): bool => $container['service'] === $addon->type->value && $container['state'] === 'running',
        );

        if (! $isRunning) {
            throw new DockyardException(':name is not running. Start it and try again.', ['name' => $addon->name]);
        }
    }

    public function hasDatabase(Addon $addon, string $database): bool
    {
        $name = $this->text($addon, $database);

        return $this->count($addon, $this->isPostgres($addon)
            ? "SELECT count(*) FROM pg_database WHERE datname = {$name};"
            : "SELECT count(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = {$name};");
    }

    /**
     * Whether the server has the user, from whatever host it connects.
     */
    public function hasUser(Addon $addon, string $username): bool
    {
        $name = $this->text($addon, $username);

        return $this->count($addon, $this->isPostgres($addon)
            ? "SELECT count(*) FROM pg_roles WHERE rolname = {$name};"
            : "SELECT count(*) FROM mysql.user WHERE User = {$name};");
    }

    /**
     * PostgreSQL would write the whole statement in the container's log when
     * it fails, password included, so its log leaves this one out.
     */
    public function createUser(Addon $addon, DatabaseLogin $login): void
    {
        $user = $this->user($addon, $login->username);
        $password = $this->text($addon, $login->password);

        $this->run(
            $addon,
            $this->isPostgres($addon)
                ? "SET log_statement = 'none'; SET log_min_error_statement = 'panic'; CREATE ROLE {$user} LOGIN PASSWORD {$password};"
                : "CREATE USER {$user} IDENTIFIED BY {$password};",
            new Message('The user [:user] could not be created', ['user' => $login->username]),
            $login->password,
        );
    }

    public function createDatabase(Addon $addon, DatabaseLogin $login): void
    {
        $database = $this->identifier($addon, $login->database);

        $this->run(
            $addon,
            $this->isPostgres($addon)
                ? "CREATE DATABASE {$database} OWNER {$this->user($addon, $login->username)};"
                : "CREATE DATABASE {$database};",
            new Message('The database [:database] could not be created', ['database' => $login->database]),
        );
    }

    /**
     * Give the user every right on the database, and on no other. In
     * PostgreSQL it already owns it: what is left is closing it to the rest,
     * which may connect to any database unless told otherwise.
     */
    public function giveRights(Addon $addon, DatabaseLogin $login): void
    {
        $this->run(
            $addon,
            $this->isPostgres($addon)
                ? "REVOKE ALL ON DATABASE {$this->identifier($addon, $login->database)} FROM PUBLIC;"
                : "GRANT ALL PRIVILEGES ON {$this->grantedDatabase($addon, $login->database)} TO {$this->user($addon, $login->username)};",
            new Message('The rights on [:database] could not be given to [:user]', ['database' => $login->database, 'user' => $login->username]),
        );
    }

    /**
     * Take back what giveRights() gave a user that stays. MySQL and MariaDB
     * keep the rights on a database that is gone, and they would come back
     * with the next one of that name; in PostgreSQL they go with it.
     */
    public function takeRights(Addon $addon, string $database, string $username): void
    {
        if ($this->isPostgres($addon) || ! $this->hasRights($addon, $database, $username)) {
            return;
        }

        $this->run(
            $addon,
            "REVOKE ALL PRIVILEGES ON {$this->grantedDatabase($addon, $database)} FROM {$this->user($addon, $username)};",
            new Message('The rights of [:user] on [:database] could not be removed', ['user' => $username, 'database' => $database]),
        );
    }

    /**
     * Delete the database with its data, if it is still there. PostgreSQL
     * refuses while something is connected to it unless it is told to
     * disconnect it, which MySQL and MariaDB do not need.
     */
    public function dropDatabase(Addon $addon, string $database): void
    {
        $name = $this->identifier($addon, $database);

        $this->run(
            $addon,
            $this->isPostgres($addon) ? "DROP DATABASE IF EXISTS {$name} WITH (FORCE);" : "DROP DATABASE IF EXISTS {$name};",
            new Message('The database [:database] could not be removed', ['database' => $database]),
        );
    }

    public function dropUser(Addon $addon, string $username): void
    {
        $user = $this->user($addon, $username);

        $this->run(
            $addon,
            $this->isPostgres($addon) ? "DROP ROLE IF EXISTS {$user};" : "DROP USER IF EXISTS {$user};",
            new Message('The user [:user] could not be removed', ['user' => $username]),
        );
    }

    private function hasRights(Addon $addon, string $database, string $username): bool
    {
        $pattern = $this->text($addon, self::grantPattern($database));

        return $this->count($addon, "SELECT count(*) FROM mysql.db WHERE Db = {$pattern} AND User = ".$this->text($addon, $username)." AND Host = '%';");
    }

    private function count(Addon $addon, string $sql): bool
    {
        $result = $this->run($addon, $sql, new Message('The databases of :name could not be read', ['name' => $addon->name]));

        return (int) trim($result->output()) > 0;
    }

    /**
     * Run $sql as the administrator.
     *
     * @param  Message  $failure  what could not be done, for the error
     * @param  string|null  $secret  a password in $sql, which the error must not repeat
     *
     * @throws DockyardException
     */
    private function run(Addon $addon, #[SensitiveParameter] string $sql, Message $failure, #[SensitiveParameter] ?string $secret = null): ProcessResult
    {
        $administrator = $addon->type->administrator($addon)
            ?? throw new DockyardException(':name is not a database: only MySQL, MariaDB and PostgreSQL add-ons have databases.', ['name' => $addon->name]);

        // A line break would turn the rest of the password into SQL.
        $password = str_replace(["\r", "\n"], '', $administrator->password);

        try {
            $result = $this->compose->exec($addon, ['sh', '-c', $this->client($addon), 'sh', $administrator->username], "{$password}\n{$sql}\n", self::TIMEOUT);
        } catch (DockyardException) {
            throw new DockyardException(':failure: :name did not answer within :seconds seconds, so it may have been done anyway.', ['failure' => $failure, 'name' => $addon->name, 'seconds' => self::TIMEOUT]);
        }

        if ($result->failed()) {
            throw $this->failed($addon, $failure, str_replace(array_filter([$secret, $password]), '***', $result->errorOutput() ?: $result->output()));
        }

        return $result;
    }

    /**
     * Why the client failed: the server does not know the administrator, is
     * not ready yet, or refused the statement. Only the line with the error
     * is kept: MariaDB repeats the whole statement before it.
     */
    private function failed(Addon $addon, Message $failure, string $output): DockyardException
    {
        if (preg_match('/ERROR 1045 |FATAL: +(role|password authentication)/', $output)) {
            return self::unknownCredentials($addon);
        }

        if (preg_match('/ERROR 200[23] |Connection refused|FATAL: +the database system is/', $output)) {
            return new DockyardException(':name is still starting. Try again in a few seconds.', ['name' => $addon->name]);
        }

        return DockyardException::commandFailed($failure, preg_match('/^.*ERROR.*$/m', $output, $error) ? $error[0] : $output);
    }

    /**
     * The server has other users or passwords than the add-on's settings.
     */
    public static function unknownCredentials(Addon $addon): DockyardException
    {
        return new DockyardException(':name does not accept the credentials in its settings: they were changed after its data was created, which keeps the first ones. Put those back, or reset its data.', ['name' => $addon->name]);
    }

    private function client(Addon $addon): string
    {
        return match ($addon->type) {
            AddonType::MariaDb => self::MARIADB,
            AddonType::Postgres => self::POSTGRES,
            default => self::MYSQL,
        };
    }

    private function isPostgres(Addon $addon): bool
    {
        return $addon->type === AddonType::Postgres;
    }

    /** A user as each engine names it: in MySQL and MariaDB, from any host. */
    private function user(Addon $addon, string $username): string
    {
        return $this->isPostgres($addon) ? $this->identifier($addon, $username) : $this->text($addon, $username)."@'%'";
    }

    private function identifier(Addon $addon, string $name): string
    {
        $quote = $this->isPostgres($addon) ? '"' : '`';

        return $quote.str_replace($quote, $quote.$quote, $name).$quote;
    }

    private function grantedDatabase(Addon $addon, string $database): string
    {
        return $this->identifier($addon, self::grantPattern($database)).'.*';
    }

    /**
     * MySQL and MariaDB read the database of a GRANT as a pattern: without
     * the backslash, the rights on `my_shop` would reach `my1shop` too.
     */
    private static function grantPattern(string $database): string
    {
        return addcslashes($database, '\\_%');
    }

    /** A string literal: PostgreSQL has no escapes in it, the others do. */
    private function text(Addon $addon, #[SensitiveParameter] string $value): string
    {
        $value = $this->isPostgres($addon) ? $value : str_replace('\\', '\\\\', $value);

        return "'".str_replace("'", "''", $value)."'";
    }
}
