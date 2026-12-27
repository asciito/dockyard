<?php

namespace App\Dockyard\Addons;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\PortUnavailableException;
use App\Dockyard\Host\Host;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Slug;
use App\Models\Addon;
use SensitiveParameter;

/**
 * What an add-on accepts as name, image tag, host port and credentials.
 * A value that breaks a rule throws a DockyardException whose message tells
 * the user what to change.
 */
final class AddonRules
{
    private const CREDENTIAL_RULES = [
        'database' => '/^[A-Za-z0-9_]{1,64}\z/',
        'username' => '/^[A-Za-z0-9_.-]{1,64}\z/',
        'bucket' => '/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]\z/',
        // Compose interpolates `$`; quotes, spaces and backslashes break shells and URLs.
        'password' => '/^[^\s\'"`$\\\\]{1,128}\z/',
    ];

    public function __construct(
        private readonly AddonAllocator $allocator,
        private readonly Host $host,
    ) {}

    /**
     * @param  string  $slug  the name, already made a slug
     * @param  Addon|null  $except  the add-on being renamed, which may keep its name
     */
    public function assertNameAvailable(string $slug, ?Addon $except = null): void
    {
        if (Slug::isReserved($slug)) {
            throw new DockyardException('The name [:slug] is reserved by Dockyard. Choose another one.', ['slug' => $slug]);
        }

        if ($this->allocator->nameTaken($slug, $except)) {
            throw new DockyardException('The name [:slug] is already used by another add-on or project. Names are hosts on the shared network, so they must be unique.', ['slug' => $slug]);
        }
    }

    /**
     * @param  string  $tag  the image tag, already trimmed
     */
    public function assertValidImageTag(string $tag): void
    {
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/', $tag)) {
            throw new DockyardException('[:tag] is not a valid image tag.', ['tag' => $tag]);
        }
    }

    /**
     * $port must be a TCP port that neither the router, nor another add-on,
     * nor another role of $addon publishes, and that nothing on this Mac
     * listens on. The port $addon already publishes for $role is not asked
     * about: while the add-on runs, it is the add-on that listens on it.
     *
     * @param  Addon|null  $addon  the add-on that would publish it; null for one not created yet
     *
     * @throws PortUnavailableException
     */
    public function assertPortAvailable(int $port, ?Addon $addon, string $role): void
    {
        if ($port < 1 || $port > 65535) {
            throw new PortUnavailableException(new Message('The port must be between 1 and 65535.'));
        }

        if ($this->allocator->portTaken($port, $addon, $role)) {
            throw new PortUnavailableException(new Message('The port :port is already used by another add-on or by the router.', ['port' => $port]));
        }

        if ($port !== ($addon?->ports[$role] ?? null) && $this->host->portInUse($port)) {
            throw new PortUnavailableException(new Message('Something on this Mac already listens on the port :port. Choose another one.', ['port' => $port]));
        }
    }

    /**
     * Every credential the type asks for is filled and uses characters the
     * image accepts; RustFS also needs keys of a minimum length.
     *
     * @throws DockyardException
     */
    public function assertValidCredentials(Addon $addon): void
    {
        foreach ($addon->type->credentialFields() as $field => $label) {
            $value = $addon->credentials[$field] ?? '';

            if ($value === '') {
                throw new DockyardException(self::missingCredential($label));
            }

            if (! preg_match(self::CREDENTIAL_RULES[$field] ?? self::CREDENTIAL_RULES['password'], $value)) {
                throw new DockyardException(self::credentialHint($field));
            }
        }

        // RustFS refuses to start with shorter keys.
        if ($addon->type === AddonType::RustFs && strlen($addon->credentials['username']) < 3) {
            throw new DockyardException('The RustFS access key needs at least 3 characters.');
        }

        if ($addon->type === AddonType::RustFs && strlen($addon->credentials['password']) < 8) {
            throw new DockyardException('The RustFS secret key needs at least 8 characters.');
        }
    }

    /**
     * The name of a database to create, in the characters of the add-on's
     * own and with the length its engine takes. PostgreSQL would cut a
     * longer name short without failing.
     *
     * @throws DockyardException
     */
    public function assertValidDatabase(AddonType $type, string $database): void
    {
        $this->assertValidValue('database', 'Database', $database, $type === AddonType::Postgres ? 63 : 64);
    }

    /**
     * The name of a user to create, as assertValidDatabase().
     *
     * @throws DockyardException
     */
    public function assertValidDatabaseUser(AddonType $type, string $username): void
    {
        $this->assertValidValue('username', 'User', $username, match ($type) {
            AddonType::MySql => 32,
            AddonType::Postgres => 63,
            default => 64,
        });
    }

    /**
     * @throws DockyardException
     */
    public function assertValidPassword(#[SensitiveParameter] string $password): void
    {
        $this->assertValidValue('password', 'Password', $password, 128);
    }

    private function assertValidValue(string $field, string $label, #[SensitiveParameter] string $value, int $length): void
    {
        if ($value === '') {
            throw new DockyardException(self::missingCredential($label));
        }

        if (strlen($value) > $length) {
            throw new DockyardException(match ($field) {
                'database' => new Message('The database name can have :count characters at most.', ['count' => $length]),
                'username' => new Message('The user can have :count characters at most.', ['count' => $length]),
                default => new Message('The password can have :count characters at most.', ['count' => $length]),
            });
        }

        if (! preg_match(self::CREDENTIAL_RULES[$field], $value)) {
            throw new DockyardException(self::credentialHint($field));
        }
    }

    /**
     * What to write in the credential labelled $label, for when it is empty.
     */
    private static function missingCredential(string $label): Message
    {
        return match ($label) {
            'Database' => new Message('Enter a database name.'),
            'User' => new Message('Enter a user.'),
            'Root password' => new Message('Enter a root password.'),
            'Access key' => new Message('Enter an access key.'),
            'Secret key' => new Message('Enter a secret key.'),
            'Bucket' => new Message('Enter a bucket.'),
            default => new Message('Enter a password.'),
        };
    }

    /**
     * Which characters the credential $field accepts, for when it has others.
     */
    private static function credentialHint(string $field): Message
    {
        return match ($field) {
            'database' => new Message('The database name can only contain letters, digits and underscores.'),
            'username' => new Message('The user can only contain letters, digits, dots, hyphens and underscores.'),
            'bucket' => new Message('The bucket must be 3–63 lowercase letters, digits, dots or hyphens.'),
            default => new Message('Passwords cannot contain spaces, quotes, `$` or backslashes.'),
        };
    }
}
