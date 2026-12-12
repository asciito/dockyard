<?php

use Tests\Support\Markdown;

/*
 * The screenshots of the docs: one set per language, made by
 * composer docs:screenshots. Every capture is described for who can't see it,
 * and its numbered marks are explained in a list right below it.
 */

/** The heaviest a screenshot may be, and both sets together. */
const MOST_BYTES_PER_IMAGE = 300 * 1024;

const MOST_BYTES_OF_ALL_IMAGES = 8 * 1024 * 1024;

test('both languages have the same screenshots', function () {
    $names = fn (string $folder) => array_map(basename(...), Markdown::filesIn($folder, 'png'));

    expect($names('docs/en/images'))->toBe($names('docs/imagenes'));
});

test('every screenshot is shown by a page of its language', function () {
    $shown = [];

    foreach (Markdown::files() as $file) {
        foreach (Markdown::images($file) as $image) {
            $shown[] = $image['path'];
        }
    }

    $unused = array_values(array_diff(
        [...Markdown::filesIn('docs/imagenes', 'png'), ...Markdown::filesIn('docs/en/images', 'png')],
        $shown,
    ));

    expect(array_map(Markdown::relative(...), $unused))->toBe([]);
});

test('every image has a text alternative and a page shows only its own language', function () {
    $problems = [];

    foreach (Markdown::files() as $file) {
        $english = str_starts_with(Markdown::relative($file), 'docs/en/');

        foreach (Markdown::images($file) as $image) {
            if ($image['alt'] === '') {
                $problems[] = Markdown::relative($file).': '.Markdown::relative($image['path']).' has no text alternative';
            }

            if (str_contains($image['path'], '/docs/imagenes/') === $english && str_contains($image['path'], '/docs/')) {
                $problems[] = Markdown::relative($file).': '.Markdown::relative($image['path']).' is in the other language';
            }
        }
    }

    expect($problems)->toBe([]);
});

test('every screenshot of a page is followed by the legend of its marks', function () {
    $missing = [];

    foreach (Markdown::files() as $file) {
        if (basename($file) === 'README.md' && in_array(Markdown::relative($file), ['README.md', 'docs/en/README.md'], true)) {
            continue;
        }

        $lines = explode("\n", Markdown::withoutCodeBlocks((string) file_get_contents($file)));

        foreach (Markdown::images($file) as $image) {
            if (! str_contains($image['path'], '/docs/imagenes/') && ! str_contains($image['path'], '/docs/en/images/')) {
                continue;
            }

            $next = array_values(array_filter(array_slice($lines, $image['line'] + 1), fn (string $line) => trim($line) !== ''))[0] ?? '';

            if (preg_match('/^1\.\s/', trim($next)) !== 1) {
                $missing[] = Markdown::relative($file).': '.basename($image['path']);
            }
        }
    }

    expect($missing)->toBe([]);
});

test('the screenshots are light enough for the repository', function () {
    $images = [...Markdown::filesIn('docs/imagenes', 'png'), ...Markdown::filesIn('docs/en/images', 'png')];
    $heavy = array_values(array_filter($images, fn (string $image) => filesize($image) > MOST_BYTES_PER_IMAGE));

    expect(array_map(Markdown::relative(...), $heavy))->toBe([])
        ->and(array_sum(array_map(filesize(...), $images)))->toBeLessThanOrEqual(MOST_BYTES_OF_ALL_IMAGES);
});
