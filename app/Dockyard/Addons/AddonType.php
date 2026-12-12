<?php

namespace App\Dockyard\Addons;

use App\Models\Addon;

/**
 * Kinds of add-on Dockyard can run for every project: databases, a cache,
 * S3-compatible storage and a mail catcher. Each describes its image, the
 * ports it listens on, where it keeps data, its credentials and the
 * environment variables an app needs to connect.
 *
 * Its texts (description(), versionHint(), portLabels() and the labels of
 * credentialFields()) are English phrases: the interface shows them through
 * `__()`, with the phrase as the key of `lang/es.json`.
 */
enum AddonType: string
{
    case MySql = 'mysql';
    case MariaDb = 'mariadb';
    case Postgres = 'postgres';
    case Redis = 'redis';
    case RustFs = 'rustfs';
    case Mailpit = 'mailpit';

    public function label(): string
    {
        return match ($this) {
            self::MySql => 'MySQL',
            self::MariaDb => 'MariaDB',
            self::Postgres => 'PostgreSQL',
            self::Redis => 'Redis',
            self::RustFs => 'RustFS (S3)',
            self::Mailpit => 'Mailpit',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::MySql => 'Relational database',
            self::MariaDb => 'MySQL-compatible database',
            self::Postgres => 'Advanced relational database',
            self::Redis => 'Cache, queues and sessions',
            self::RustFs => 'S3-compatible storage',
            self::Mailpit => 'Catches the emails your apps send',
        };
    }

    public function initials(): string
    {
        return match ($this) {
            self::MySql => 'My',
            self::MariaDb => 'Ma',
            self::Postgres => 'Pg',
            self::Redis => 'Rd',
            self::RustFs => 'Rf',
            self::Mailpit => 'Mp',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::MySql => '#00758f',
            self::MariaDb => '#c0765a',
            self::Postgres => '#336791',
            self::Redis => '#d82c20',
            self::RustFs => '#0062ff',
            self::Mailpit => '#0c7ba6',
        };
    }

    /**
     * Exact versions offered, the first one the default, pinned in
     * config/dockyard.php, never a moving tag such as `latest`.
     *
     * @return list<string>
     */
    public function versions(): array
    {
        return array_values(config("dockyard.addon_versions.{$this->value}"));
    }

    /**
     * What changing the version does to the data of an instance that already
     * has some.
     */
    public function versionHint(): string
    {
        return match ($this) {
            self::Postgres => 'PostgreSQL does not open data from another major version: when you change it, reset the data or export and import it.',
            self::MySql, self::MariaDb => 'Upgrading updates the data and cannot be undone; downgrading may keep it from starting.',
            default => 'The data works across versions.',
        };
    }

    public function image(string $version): string
    {
        return match ($this) {
            self::MySql => "mysql:{$version}",
            self::MariaDb => "mariadb:{$version}",
            self::Postgres => "postgres:{$version}-alpine",
            self::Redis => "redis:{$version}-alpine",
            self::RustFs => "rustfs/rustfs:{$version}",
            self::Mailpit => "axllent/mailpit:{$version}",
        };
    }

    /**
     * Ports inside the container, keyed by role. The first one is the main
     * port used in connection details.
     *
     * @return array<string, int>
     */
    public function ports(): array
    {
        return match ($this) {
            self::MySql, self::MariaDb => ['main' => 3306],
            self::Postgres => ['main' => 5432],
            self::Redis => ['main' => 6379],
            self::RustFs => ['main' => 9000, 'web' => 9001],
            self::Mailpit => ['main' => 1025, 'web' => 8025],
        };
    }

    /** Role of the main port: the first of ports(). */
    public function mainRole(): string
    {
        return (string) array_key_first($this->ports());
    }

    /** @return array<string, string> */
    public function portLabels(): array
    {
        return match ($this) {
            self::RustFs => ['main' => 'S3 API', 'web' => 'Console'],
            self::Mailpit => ['main' => 'SMTP', 'web' => 'Web'],
            default => ['main' => 'Port'],
        };
    }

    /** Path of the web UI on its port: the RustFS console answers only under its own. */
    public function webPath(): string
    {
        return match ($this) {
            self::RustFs => '/rustfs/console/',
            default => '',
        };
    }

    /** Role of the port that serves a web UI, routed through Caddy at <name>.localhost. */
    public function webPort(): ?string
    {
        return isset($this->ports()['web']) ? 'web' : null;
    }

    /** Folder inside the container where the image keeps its data: the volume goes there. */
    public function dataPath(): string
    {
        return match ($this) {
            self::MySql, self::MariaDb => '/var/lib/mysql',
            self::Postgres => '/var/lib/postgresql/data',
            self::Redis, self::RustFs, self::Mailpit => '/data',
        };
    }

    /**
     * Editable credential fields and their labels.
     *
     * @return array<string, string>
     */
    public function credentialFields(): array
    {
        return match ($this) {
            self::MySql, self::MariaDb => ['database' => 'Database', 'username' => 'User', 'password' => 'Password', 'root_password' => 'Root password'],
            self::Postgres => ['database' => 'Database', 'username' => 'User', 'password' => 'Password'],
            self::Redis => ['password' => 'Password'],
            self::RustFs => ['username' => 'Access key', 'password' => 'Secret key', 'bucket' => 'Bucket'],
            self::Mailpit => [],
        };
    }

    /**
     * Whether the credential $field is a password or a secret key: the
     * interface hides its value until asked.
     */
    public function isSecret(string $field): bool
    {
        return str_contains($field, 'password');
    }

    /**
     * Whether it is a database, which creates its user and password only
     * when it starts on empty data.
     */
    public function isDatabase(): bool
    {
        return in_array($this, [self::MySql, self::MariaDb, self::Postgres], true);
    }

    /**
     * The credential fields shown in the connection details. The root password
     * of MySQL and MariaDB is only for administration: it stays in the settings.
     *
     * @return array<string, string>
     */
    public function connectionFields(): array
    {
        return array_diff_key($this->credentialFields(), ['root_password' => true]);
    }

    /**
     * @param  callable(): string  $secret
     * @return array<string, string>
     */
    public function defaultCredentials(callable $secret): array
    {
        $defaults = [
            'database' => 'dockyard',
            'username' => 'dockyard',
            'password' => $secret(),
            'root_password' => $secret(),
            'bucket' => 'dockyard',
        ];

        return array_intersect_key($defaults, $this->credentialFields());
    }

    /**
     * Environment of the container.
     *
     * @return array<string, string>
     */
    public function environment(Addon $addon): array
    {
        $c = $addon->credentials;

        return match ($this) {
            self::MySql => ['MYSQL_ROOT_PASSWORD' => $c['root_password'], 'MYSQL_DATABASE' => $c['database'], 'MYSQL_USER' => $c['username'], 'MYSQL_PASSWORD' => $c['password']],
            self::MariaDb => ['MARIADB_ROOT_PASSWORD' => $c['root_password'], 'MARIADB_DATABASE' => $c['database'], 'MARIADB_USER' => $c['username'], 'MARIADB_PASSWORD' => $c['password']],
            self::Postgres => ['POSTGRES_DB' => $c['database'], 'POSTGRES_USER' => $c['username'], 'POSTGRES_PASSWORD' => $c['password']],
            self::Redis => [],
            self::RustFs => [
                'RUSTFS_ACCESS_KEY' => $c['username'],
                'RUSTFS_SECRET_KEY' => $c['password'],
                'RUSTFS_ADDRESS' => ':9000',
                'RUSTFS_CONSOLE_ENABLE' => 'true',
                'RUSTFS_CONSOLE_ADDRESS' => ':9001',
            ],
            self::Mailpit => ['MP_DATABASE' => '/data/mailpit.db'],
        };
    }

    /**
     * Replaces the image's entrypoint. RustFS reads a folder in /data as a
     * bucket, so the configured one is created before its own entrypoint runs.
     *
     * @return list<string>|null
     */
    public function entrypoint(Addon $addon): ?array
    {
        return match ($this) {
            self::RustFs => ['sh', '-c', 'mkdir -p /data/'.escapeshellarg($addon->credentials['bucket'] ?: 'dockyard').' && exec /etc/rustfs/entrypoint.sh rustfs'],
            default => null,
        };
    }

    /** @return list<string>|null */
    public function command(Addon $addon): ?array
    {
        return match ($this) {
            self::Redis => ['redis-server', '--appendonly', 'yes', '--requirepass', $addon->credentials['password']],
            default => null,
        };
    }

    /**
     * Variables an app (Laravel naming) needs to connect from $host:$port.
     *
     * @return array<string, string>
     */
    public function dotenv(Addon $addon, string $host, int $port): array
    {
        $c = $addon->credentials;

        return match ($this) {
            self::MySql, self::MariaDb, self::Postgres => [
                'DB_CONNECTION' => match ($this) {
                    self::MySql => 'mysql',
                    self::MariaDb => 'mariadb',
                    default => 'pgsql',
                },
                'DB_HOST' => $host,
                'DB_PORT' => (string) $port,
                'DB_DATABASE' => $c['database'],
                'DB_USERNAME' => $c['username'],
                'DB_PASSWORD' => $c['password'],
            ],
            self::Redis => ['REDIS_HOST' => $host, 'REDIS_PORT' => (string) $port, 'REDIS_PASSWORD' => $c['password']],
            // As in the Laravel documentation ("File Storage").
            self::RustFs => [
                'FILESYSTEM_DISK' => 's3',
                'AWS_ACCESS_KEY_ID' => $c['username'],
                'AWS_SECRET_ACCESS_KEY' => $c['password'],
                'AWS_DEFAULT_REGION' => 'us-east-1',
                'AWS_BUCKET' => $c['bucket'],
                'AWS_ENDPOINT' => "http://{$host}:{$port}",
                'AWS_USE_PATH_STYLE_ENDPOINT' => 'true',
            ],
            self::Mailpit => ['MAIL_MAILER' => 'smtp', 'MAIL_HOST' => $host, 'MAIL_PORT' => (string) $port],
        };
    }

    /**
     * The connection URL with its credentials, for the add-ons whose clients
     * take one. RustFS and Mailpit have none: their URL would only repeat the
     * host and the port. $scheme replaces the type's own, for a client that
     * names it differently (TablePlus takes `mariadb://`). Every value is URL
     * encoded.
     */
    public function url(Addon $addon, string $host, int $port, ?string $scheme = null): ?string
    {
        $ownScheme = match ($this) {
            self::MySql, self::MariaDb => 'mysql',
            self::Postgres => 'postgresql',
            self::Redis => 'redis',
            self::RustFs, self::Mailpit => null,
        };

        if ($ownScheme === null) {
            return null;
        }

        $c = $addon->credentials;
        $user = rawurlencode($c['username'] ?? '');
        $password = rawurlencode($c['password'] ?? '');
        $database = isset($c['database']) ? '/'.rawurlencode($c['database']) : '';

        return ($scheme ?? $ownScheme)."://{$user}:{$password}@{$host}:{$port}{$database}";
    }
}
