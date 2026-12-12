<?php

use Tests\Support\Markdown;

/*
 * The documentation is a set of small Markdown files, in Spanish and
 * English, that link to each other and to the code, and comments in the
 * code cite it back. These tests keep every relative link pointing at a file
 * that exists and every #anchor pointing at a heading that exists, so moving
 * or renaming a page cannot silently break the docs.
 */

/** The folders and files whose comments cite the docs. */
const CODE_CITING_THE_DOCS = ['app', 'config', 'resources', 'routes', 'tests', '.githooks', '.env.example'];

test('every relative link in the documentation points to an existing file', function () {
    $broken = [];

    foreach (Markdown::files() as $file) {
        foreach (Markdown::links($file) as $link) {
            if (! file_exists($link['target'])) {
                $broken[] = Markdown::relative($file).' -> '.$link['link'];
            }
        }
    }

    expect($broken)->toBe([]);
});

test('every anchor in the documentation points to a heading of its document', function () {
    $broken = [];

    foreach (Markdown::files() as $file) {
        foreach (Markdown::links($file) as $link) {
            if ($link['anchor'] === null || ! str_ends_with($link['target'], '.md') || ! is_file($link['target'])) {
                continue;
            }

            if (! in_array($link['anchor'], Markdown::anchors($link['target']), true)) {
                $broken[] = Markdown::relative($file).' -> '.$link['link'];
            }
        }
    }

    expect($broken)->toBe([]);
});

test('every page and anchor of the docs that the code cites exists', function () {
    $root = Markdown::root();
    $withoutAccents = fn (string $text) => strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    $broken = [];

    $files = [];

    foreach (CODE_CITING_THE_DOCS as $path) {
        if (is_file("{$root}/{$path}")) {
            $files[] = "{$root}/{$path}";

            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$path}", FilesystemIterator::SKIP_DOTS)) as $file) {
            if (in_array($file->getExtension(), ['php', 'css', 'js', 'json', 'md', 'yaml', 'yml', 'sh', ''], true)
                && ! str_contains($file->getPathname(), '/tests/Browser/Screenshots/')) {
                $files[] = $file->getPathname();
            }
        }
    }

    foreach ($files as $file) {
        preg_match_all('~\bdocs/[\w/.-]+\.md(?:#([\p{L}\p{N}_-]+))?~u', (string) file_get_contents($file), $citations, PREG_SET_ORDER);

        foreach ($citations as $citation) {
            [$page] = explode('#', $citation[0], 2);
            $anchor = $citation[1] ?? '';

            if (! is_file("{$root}/{$page}")) {
                $broken[] = Markdown::relative($file).' -> '.$citation[0];

                continue;
            }

            if ($anchor !== '' && ! in_array($withoutAccents($anchor), array_map($withoutAccents, Markdown::anchors("{$root}/{$page}")), true)) {
                $broken[] = Markdown::relative($file).' -> '.$citation[0];
            }
        }
    }

    expect($broken)->toBe([]);
});
