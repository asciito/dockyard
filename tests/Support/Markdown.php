<?php

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Reads the documentation's Markdown for the tests of tests/Unit/Documentation.
 *
 * Unit tests don't boot Laravel, so paths come from the repository root
 * and files are read with plain PHP.
 */
final class Markdown
{
    /** The guides at the repository root that people read. */
    public const ROOT_FILES = ['README.md', 'AGENTS.md', 'CONTRIBUTING.md', 'SECURITY.md'];

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * $file relative to the repository root.
     */
    public static function relative(string $file): string
    {
        return substr($file, strlen(self::root()) + 1);
    }

    /**
     * The Markdown files people read: everything in docs/ and the guides at the root.
     *
     * @return list<string>
     */
    public static function files(): array
    {
        $root = self::root();
        $files = [];

        foreach (self::filesIn('docs', 'md') as $file) {
            $files[] = $file;
        }

        foreach (self::ROOT_FILES as $name) {
            if (is_file($root.'/'.$name)) {
                $files[] = $root.'/'.$name;
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Every file under $folder of the repository with $extension.
     *
     * @return list<string>
     */
    public static function filesIn(string $folder, string $extension): array
    {
        $path = self::root().'/'.$folder;

        if (! is_dir($path)) {
            return [];
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === $extension) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /**
     * Every relative link in $file, with the file it resolves to.
     *
     * @return list<array{link: string, target: string, anchor: ?string}>
     */
    public static function links(string $file): array
    {
        preg_match_all('/\]\(([^)\s]+)\)/', self::prose($file), $matches);

        $links = [];

        foreach ($matches[1] as $link) {
            if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $link) === 1) {
                continue;
            }

            [$path, $anchor] = array_pad(explode('#', $link, 2), 2, null);
            $path = rawurldecode($path);

            $links[] = [
                'link' => $link,
                'target' => $path === '' ? $file : self::normalize(dirname($file).'/'.$path),
                'anchor' => $anchor === null ? null : rawurldecode($anchor),
            ];
        }

        return $links;
    }

    /**
     * The images of $file, in order.
     *
     * @return list<array{alt: string, path: string, line: int}>
     */
    public static function images(string $file): array
    {
        $images = [];

        foreach (explode("\n", self::withoutCodeBlocks((string) file_get_contents($file))) as $index => $line) {
            preg_match_all('/!\[([^\]]*)\]\(([^)\s]+)\)/', $line, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $images[] = ['alt' => trim($match[1]), 'path' => self::normalize(dirname($file).'/'.rawurldecode($match[2])), 'line' => $index];
            }
        }

        return $images;
    }

    /**
     * The anchors a Markdown file offers: GitHub's slug of each heading
     * (accents kept, a -1, -2… suffix for repeats) and every explicit <a id>.
     *
     * @return list<string>
     */
    public static function anchors(string $file): array
    {
        $anchors = [];
        $timesSeen = [];

        foreach (self::headings($file) as $heading) {
            $slug = self::slug($heading['text']);
            $repeats = $timesSeen[$slug] ?? 0;
            $timesSeen[$slug] = $repeats + 1;

            $anchors[] = $repeats === 0 ? $slug : "{$slug}-{$repeats}";
        }

        return [...$anchors, ...self::explicitAnchors($file)];
    }

    /**
     * The ids of the <a id="…"> anchors of $file.
     *
     * @return list<string>
     */
    public static function explicitAnchors(string $file): array
    {
        preg_match_all('/<a id="([^"]+)"/', self::withoutCodeBlocks((string) file_get_contents($file)), $explicit);

        return $explicit[1];
    }

    /**
     * The headings of $file, in order.
     *
     * @return list<array{level: int, text: string}>
     */
    public static function headings(string $file): array
    {
        preg_match_all('/^(#{1,6})\s+(.+?)\s*#*\s*$/m', self::withoutCodeBlocks((string) file_get_contents($file)), $matches, PREG_SET_ORDER);

        return array_map(fn (array $match) => ['level' => strlen($match[1]), 'text' => $match[2]], $matches);
    }

    /**
     * GitHub's heading slug: lower case, punctuation removed, spaces as hyphens.
     */
    public static function slug(string $heading): string
    {
        $slug = mb_strtolower(trim($heading));
        $slug = (string) preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $slug);

        return str_replace(' ', '-', $slug);
    }

    /**
     * How many of each block $file holds: what both languages of a document share.
     *
     * @return array{images: int, codeBlocks: int, mermaidDiagrams: int, tableRows: int}
     */
    public static function structure(string $file): array
    {
        $text = (string) file_get_contents($file);
        $prose = self::withoutCodeBlocks($text);

        return [
            'images' => count(self::images($file)),
            'codeBlocks' => preg_match_all('/^[ \t]*```/m', $text) / 2,
            'mermaidDiagrams' => preg_match_all('/^[ \t]*```mermaid\s*$/m', $text),
            'tableRows' => preg_match_all('/^\|.*\|\s*$/m', $prose),
        ];
    }

    /**
     * The file's text without code blocks or inline code, where a link is only an example.
     */
    public static function prose(string $file): string
    {
        return (string) preg_replace('/`[^`\n]*`/', '', self::withoutCodeBlocks((string) file_get_contents($file)));
    }

    public static function withoutCodeBlocks(string $text): string
    {
        return (string) preg_replace('/^[ \t]*```.*?^[ \t]*```/ms', '', $text);
    }

    /**
     * $path without `.` and `..` segments, so two links to one file compare equal.
     */
    public static function normalize(string $path): string
    {
        $parts = [];

        foreach (explode('/', $path) as $part) {
            if ($part === '..' && $parts !== [] && end($parts) !== '..' && end($parts) !== '') {
                array_pop($parts);
            } elseif ($part !== '.' && ($part !== '' || $parts === [])) {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }
}
