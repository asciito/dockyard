<?php

/*
 * Every screen is built from the design system (docs/diseno/README.md):
 * outside resources/views/dock, views use <dock:…> components and semantic
 * tokens, never third-party tags, raw palette colours or arbitrary values.
 */

use Illuminate\Support\Facades\Blade;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/*
 * Known deviations, each with whoever settles it. None today.
 *
 * @var array<string, list<string>>
 */
const ALLOWED_ARBITRARY_VALUES = [];

test('every view compiles to valid PHP', function () {
    $violations = [];

    foreach (viewPaths() as $path) {
        try {
            token_get_all(Blade::compileString(viewSource($path)), TOKEN_PARSE);
        } catch (ParseError $error) {
            $violations[] = "{$path} — {$error->getMessage()}";
        }
    }

    expect($violations)->toBe([]);
});

test('views outside the UI library use only dock components', function () {
    $violations = viewViolations(
        applicationViewSources(),
        '/<\/?(?:x-[\w.:-]+|[a-z][\w-]*:[\w.-]+)/i',
        fn (string $tag) => ! preg_match('/^<\/?(?:dock:|livewire:|x-slot\b)/', $tag),
    );

    expect($violations)->toBe([]);
});

test('views outside the UI library use no raw palette colours', function () {
    $palette = 'slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';

    $violations = viewViolations(
        applicationViewSources(),
        "/\b[a-z]+(?:-[a-z]+)*-(?:(?:{$palette})-\d{2,3}|black|white)(?:\/\d+)?\b/",
    );

    expect($violations)->toBe([]);
});

test('views outside the UI library use no arbitrary values', function () {
    $violations = viewViolations(
        applicationViewSources(),
        '/(?<![\w$>])[a-z][a-z0-9-]*-\[[^\]\s]+\]|\[[&@][^\]\s]*\]:/',
        fn (string $match, string $path) => array_diff([$match], ALLOWED_ARBITRARY_VALUES[$path] ?? []) !== [],
    );

    expect($violations)->toBe([]);
});

/*
 * Views decide nothing (docs/arquitectura/interfaz.md#reglas-de-un-componente):
 * their component prepares the data, so outside the UI library there is no
 * @php, no match and no unescaped echo. A sentence with code in it is built
 * escaped with App\View\InlineCode.
 */
test('views outside the UI library leave the logic to their component', function () {
    $violations = viewViolations(applicationViewSources(), '/\{!!|@php\b|\bmatch\s*\(/');

    expect($violations)->toBe([]);
});

/*
 * A value echoed between quotes in wire:click is HTML-escaped, but the
 * browser unescapes the attribute before Livewire evaluates it as
 * JavaScript: a quote in the value ends the string and runs the rest.
 * Values reach actions as data through Js::from().
 */
test('views pass values to wire:click actions as data', function () {
    $violations = viewViolations(
        collect(viewPaths())->mapWithKeys(fn (string $path) => [$path => viewSource($path)])->all(),
        '/wire:click(?:\.[\w.-]+)*="[^"]*\'\{\{[^"]*"/',
    );

    expect($violations)->toBe([]);
});

/**
 * Every match of $pattern in each source, as "path:line — match", skipping
 * the ones $isViolation rejects. A repeated match in one view is listed once.
 *
 * @param  array<string, string>  $sources  View path => source
 * @param  (Closure(string, string): bool)|null  $isViolation
 * @return list<string>
 */
function viewViolations(array $sources, string $pattern, ?Closure $isViolation = null): array
{
    $violations = [];

    foreach ($sources as $path => $source) {
        preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE);
        $seen = [];

        foreach ($matches[0] as [$match, $offset]) {
            if (isset($seen[$match]) || ($isViolation && ! $isViolation($match, $path))) {
                continue;
            }

            $seen[$match] = true;
            $violations[] = $path.':'.(substr_count($source, "\n", 0, $offset) + 1)." — {$match}";
        }
    }

    return $violations;
}

/**
 * @return array<string, string>
 */
function applicationViewSources(): array
{
    return collect(applicationViewPaths())->mapWithKeys(fn (string $path) => [$path => viewSource($path)])->all();
}

/**
 * Every Blade view, relative to resources/views. Never empty: a walk that
 * finds nothing would make every rule pass without checking anything.
 *
 * @return list<string>
 */
function viewPaths(): array
{
    $files = Finder::create()->files()->in(resource_path('views'))->name('*.blade.php');

    $paths = collect(iterator_to_array($files, false))
        ->map(fn (SplFileInfo $file) => str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname()))
        ->sort()
        ->values()
        ->all();

    expect($paths)->not->toBeEmpty();

    return $paths;
}

function viewSource(string $path): string
{
    return (string) file_get_contents(resource_path("views/{$path}"));
}

/**
 * The views that build screens: everything outside the UI library.
 *
 * @return list<string>
 */
function applicationViewPaths(): array
{
    $paths = array_values(array_filter(viewPaths(), fn (string $path) => ! str_starts_with($path, 'dock/')));

    expect($paths)->not->toBeEmpty();

    return $paths;
}
