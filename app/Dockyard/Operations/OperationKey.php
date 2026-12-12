<?php

namespace App\Dockyard\Operations;

use App\Dockyard\Support\Slug;
use InvalidArgumentException;
use Stringable;

/**
 * Which operation this is: its type and, for the types that act on one
 * project or add-on, its subject (`project:shop`, `addon:mysql`,
 * `thumbnail:shop`, `router`, `runtime`). The type keeps keys apart from slugs, so a
 * project called `router` never shares files with the router's operation.
 */
final class OperationKey implements Stringable
{
    private const SEPARATOR = ':';

    /**
     * @throws InvalidArgumentException when the subject is missing, left over or not a slug
     */
    private function __construct(
        public readonly OperationType $type,
        public readonly ?string $subject = null,
    ) {
        $valid = $type->hasSubject()
            ? $subject !== null && Slug::isValid($subject)
            : $subject === null;

        if (! $valid) {
            throw self::invalid($type->value.($subject === null ? '' : self::SEPARATOR.$subject));
        }
    }

    public static function project(string $slug): self
    {
        return new self(OperationType::Project, $slug);
    }

    public static function addon(string $key): self
    {
        return new self(OperationType::Addon, $key);
    }

    public static function thumbnail(string $slug): self
    {
        return new self(OperationType::Thumbnail, $slug);
    }

    public static function router(): self
    {
        return new self(OperationType::Router);
    }

    public static function teardown(): self
    {
        return new self(OperationType::Teardown);
    }

    public static function thumbnails(): self
    {
        return new self(OperationType::Thumbnails);
    }

    public static function certificateAuthority(): self
    {
        return new self(OperationType::CertificateAuthority);
    }

    public static function cli(): self
    {
        return new self(OperationType::Cli);
    }

    public static function runtime(): self
    {
        return new self(OperationType::Runtime);
    }

    public static function launch(): self
    {
        return new self(OperationType::Launch);
    }

    public static function setup(): self
    {
        return new self(OperationType::Setup);
    }

    public static function volumes(): self
    {
        return new self(OperationType::Volumes);
    }

    /**
     * Read a key written by value(), such as the `--operation=` of a command
     * the app spawned.
     *
     * @throws InvalidArgumentException when $value is not a valid key
     */
    public static function parse(string $value): self
    {
        $parts = explode(self::SEPARATOR, $value, 2);
        $type = OperationType::tryFrom($parts[0]);

        if ($type === null) {
            throw self::invalid($value);
        }

        return new self($type, $parts[1] ?? null);
    }

    /**
     * Like parse(), but null when $value is not a valid key.
     */
    public static function tryParse(string $value): ?self
    {
        try {
            return self::parse($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * The key whose fileName() is $name, or null when no key has that name.
     */
    public static function fromFileName(string $name): ?self
    {
        $parts = explode('.', $name, 2);

        return self::tryParse(implode(self::SEPARATOR, $parts));
    }

    /**
     * The key as text: `project:shop`, or just the type when it has no subject.
     */
    public function value(): string
    {
        return $this->subject === null ? $this->type->value : $this->type->value.self::SEPARATOR.$this->subject;
    }

    /**
     * The name of the operation's state and log files, without extension:
     * `project.shop` or `router`. A slug has no dots, so two keys never share
     * a name, and it never leaves the folder it is put in.
     */
    public function fileName(): string
    {
        return $this->subject === null ? $this->type->value : "{$this->type->value}.{$this->subject}";
    }

    public function __toString(): string
    {
        return $this->value();
    }

    private static function invalid(string $value): InvalidArgumentException
    {
        return new InvalidArgumentException("[{$value}] is not a valid operation key.");
    }
}
