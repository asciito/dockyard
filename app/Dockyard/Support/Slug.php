<?php

namespace App\Dockyard\Support;

use App\Dockyard\Exceptions\DockyardException;
use Illuminate\Support\Str;

/**
 * The slug of a project or an add-on: a DNS label that names its domain
 * (`<slug>.localhost`), its files under ~/.dockyard and its Compose project.
 */
final class Slug
{
    /**
     * Turn a folder or display name into a DNS-label-safe slug:
     * lowercase ASCII, digits and single hyphens, max 63 chars.
     *
     * @throws DockyardException when $value has no letters or digits to keep
     */
    public static function make(string $value): string
    {
        $slug = Str::slug(Str::ascii(str_replace(['_', '.'], '-', $value)));
        $slug = trim(substr($slug, 0, 63), '-');

        if ($slug === '') {
            throw new DockyardException('Cannot build a valid project name from [:value].', ['value' => $value]);
        }

        return $slug;
    }

    /**
     * Whether $value is already a slug: one DNS label of lowercase letters,
     * digits and inner hyphens, up to 63 characters.
     */
    public static function isValid(string $value): bool
    {
        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $value);
    }

    /**
     * Whether a project or add-on may not use $slug: it would share the
     * Compose project or files of something Dockyard runs itself.
     */
    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::reservedNames(), true) || str_starts_with($slug, self::reservedPrefix());
    }

    /**
     * The names Dockyard keeps for itself (`dockyard.reserved.names`).
     *
     * @return list<string>
     */
    public static function reservedNames(): array
    {
        return array_values(config('dockyard.reserved.names'));
    }

    /**
     * Any name that starts with this is reserved too (`dockyard.reserved.prefix`).
     */
    public static function reservedPrefix(): string
    {
        return config('dockyard.reserved.prefix');
    }
}
