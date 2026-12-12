<?php

/*
 * The docs and the code describe the app as it is, without the history of
 * how it was built: no decision, assumption or audit identifiers (D-12,
 * S-04, SEC-03), no phases, and no links to the planning files that held
 * them. A reference like that points a reader at a file that no longer
 * exists, so it is rewritten in words.
 */

/**
 * What gives a development reference away, by name.
 */
const DEVELOPMENT_REFERENCES = [
    'decision or assumption' => '/\b[DS]-\d{2,3}\b/',
    'audit finding' => '/\b(SEC|DOM|APP|TST|REP|PLT|VOC|PER|ABR)-\d{1,3}\b/',
    'sub-phase number' => '/\bF\d{1,2}\.\d{1,2}\b/',
    'phase' => '/(sub-?)?(phase|fase)s?\s+\d|sub-?(phase|fase)/i',
    'planning file' => '/docs\/(plan|auditoria)|estado\.md|decisiones|trazabilidad|convenciones\.md|arquitectura-objetivo/',
    'dangling reference' => '/\((decisions?|findings?|assumptions?|suppositions?|decisi[oó]n(es)?|hallazgos?|supuestos?)\s*$/im',
];

/**
 * The text files of the repository that people read: the docs, the code,
 * the configuration and the tooling.
 *
 * @return list<string> Paths relative to the repository root.
 */
function readableFiles(): array
{
    $root = dirname(__DIR__, 3);
    $folders = ['app', 'bootstrap', 'config', 'database', 'docs', 'lang', 'resources', 'routes', 'stubs', 'tests', '.github', '.githooks', '.ai'];
    $rootFiles = ['README.md', 'CONTRIBUTING.md', 'SECURITY.md', 'AGENTS.md', 'composer.json', 'package.json', '.env.example', '.gitignore'];
    $binary = ['png', 'jpg', 'jpeg', 'gif', 'ico', 'icns', 'svg', 'webp', 'woff', 'woff2', 'ttf', 'zip', 'sqlite', 'pem', 'key'];

    $files = [];

    foreach ($folders as $folder) {
        if (! is_dir("{$root}/{$folder}")) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && ! in_array(strtolower($file->getExtension()), $binary, true)) {
                $files[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }
    }

    foreach ($rootFiles as $name) {
        if (is_file("{$root}/{$name}")) {
            $files[] = $name;
        }
    }

    sort($files);

    return array_values(array_filter(
        $files,
        fn (string $path) => $path !== 'tests/Unit/Documentation/DevelopmentReferencesTest.php'
            && ! str_starts_with($path, 'tests/Browser/Screenshots/')
            && ! str_starts_with($path, 'tests/Browser/Traces/'),
    ));
}

test('no doc or code comment cites a decision, a finding or a phase', function () {
    $found = [];

    foreach (readableFiles() as $path) {
        $lines = file(dirname(__DIR__, 3).'/'.$path, FILE_IGNORE_NEW_LINES) ?: [];

        foreach ($lines as $number => $line) {
            foreach (DEVELOPMENT_REFERENCES as $name => $pattern) {
                if (preg_match($pattern, $line) === 1) {
                    $found[] = "{$path}:".($number + 1)." ({$name}): ".trim($line);
                }
            }
        }
    }

    expect($found)->toBe([]);
});

test('the docs do not talk about phases', function () {
    $found = [];

    foreach (readableFiles() as $path) {
        if (! str_starts_with($path, 'docs/') || ! str_ends_with($path, '.md')) {
            continue;
        }

        $pattern = str_starts_with($path, 'docs/en/') ? '/\bphases?\b/i' : '/\bfases?\b/i';
        $lines = file(dirname(__DIR__, 3).'/'.$path, FILE_IGNORE_NEW_LINES) ?: [];

        foreach ($lines as $number => $line) {
            if (preg_match($pattern, $line) === 1) {
                $found[] = "{$path}:".($number + 1).': '.trim($line);
            }
        }
    }

    expect($found)->toBe([]);
});
