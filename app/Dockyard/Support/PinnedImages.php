<?php

namespace App\Dockyard\Support;

/**
 * Picks one of the pinned images of a language (config dockyard.compose_images
 * and dockyard.tool_images) for the version a project asks for.
 */
final class PinnedImages
{
    /**
     * The image of the series $version belongs to (`8.3`, `8.3.12`, `v22`,
     * `php-8.3`), or the first one, the default, when none matches.
     *
     * @param  array<int|string, string>  $images  images by series, the default first
     */
    public static function pick(array $images, ?string $version): string
    {
        $version = ltrim((string) preg_replace('/^[a-z]+-/', '', (string) $version), 'v');

        foreach ($images as $series => $image) {
            if ($version === (string) $series || str_starts_with($version, "{$series}.")) {
                return $image;
            }
        }

        return (string) reset($images);
    }

    /**
     * The Node series a version of Laravel was released with: its own row of
     * $laravelNode, or the newest row for a Laravel newer than every row.
     *
     * @param  array<int|string, string>  $laravelNode  the Node series by major version of Laravel
     */
    public static function laravelNode(array $laravelNode, ?string $laravel): ?string
    {
        if ($laravel === null || $laravelNode === [] || ! preg_match('/^v?(\d+)/', $laravel, $matches)) {
            return null;
        }

        $major = (int) $matches[1];
        $newest = max(array_map(intval(...), array_keys($laravelNode)));

        return $laravelNode[$major] ?? ($major > $newest ? $laravelNode[$newest] : null);
    }
}
