<?php

use Symfony\Component\Finder\Finder;

/*
 * Composer skips a class that does not sit where PSR-4 expects it, and
 * `composer dump-autoload` only warns about it. A helper declared inside a
 * test file works while that file is loaded and then breaks silently, so
 * every class under tests/ must match its namespace and path.
 */

test('every class under tests is declared where the autoloader expects it', function () {
    $misplaced = [];

    foreach (Finder::create()->files()->in(dirname(__DIR__))->name('*.php')->sortByName() as $file) {
        $source = $file->getContents();

        if (! preg_match_all('/^\s*(?:(?:final|abstract|readonly)\s+)*(?:class|trait|interface|enum)\s+(?!extends\b|implements\b)(\w+)/m', $source, $declarations)) {
            continue;
        }

        preg_match('/^namespace\s+([^;]+);/m', $source, $namespace);

        $expected = 'Tests\\'.str_replace('/', '\\', substr($file->getRelativePathname(), 0, -4));

        foreach ($declarations[1] as $name) {
            $declared = trim(($namespace[1] ?? '').'\\'.$name, '\\');

            if ($declared !== $expected) {
                $misplaced[] = "tests/{$file->getRelativePathname()} declares {$declared}, expected {$expected}";
            }
        }
    }

    expect($misplaced)->toBe([]);
});
