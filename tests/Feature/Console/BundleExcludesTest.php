<?php

use App\Console\BundleCheck;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;

/*
 * The build copies the project folder from the disk and removes what
 * cleanup_exclude_files lists; BundleCheck then accepts only what
 * ALLOWED_AT_THE_TOP lists. Every entry at the top of the project must be in
 * exactly one of the two lists, or a new file would either ship in the app
 * or fail every build.
 */

/**
 * The top-level names the root .gitignore ignores, as patterns.
 *
 * @return list<string>
 */
$ignoredAtTheTop = function (): array {
    $patterns = [];

    foreach (file(base_path('.gitignore'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '!')) {
            continue;
        }

        $pattern = trim($line, '/');

        if (! str_contains($pattern, '/')) {
            $patterns[] = $pattern;
        }
    }

    return $patterns;
};

$excluded = fn (string $name): bool => collect(config('nativephp.cleanup_exclude_files'))
    ->contains(fn (string $pattern) => fnmatch($pattern, $name));

$allowed = fn (string $name): bool => in_array($name, BundleCheck::ALLOWED_AT_THE_TOP, true);

test('every entry at the top of the project is either bundled or left out', function () use ($ignoredAtTheTop, $excluded, $allowed) {
    $ignored = $ignoredAtTheTop();
    $wrong = [];

    foreach (array_diff((array) scandir(base_path()), ['.', '..', '.git']) as $name) {
        if (collect($ignored)->contains(fn (string $pattern) => fnmatch($pattern, $name))) {
            continue;
        }

        if ($excluded($name) === $allowed($name)) {
            $wrong[] = $excluded($name) ? "{$name} is both excluded and allowed" : "{$name} is neither excluded nor allowed";
        }
    }

    expect($wrong)->toBe([]);
});

test('every top-level path git ignores is either bundled or left out', function () use ($ignoredAtTheTop, $excluded, $allowed) {
    $wrong = array_values(array_filter(
        $ignoredAtTheTop(),
        fn (string $pattern) => $excluded($pattern) === $allowed($pattern),
    ));

    expect($wrong)->toBe([]);
});

test('every stub goes in the bundle', function () use ($excluded) {
    $names = collect(File::allFiles(base_path('stubs')))->map(fn (SplFileInfo $file) => "stubs/{$file->getRelativePathname()}");

    expect($names)->not->toBeEmpty()
        ->and($names->filter($excluded)->values()->all())->toBe([]);
});

test('what is only for development is left out of the bundle', function () {
    expect(config('nativephp.cleanup_exclude_files'))->toContain(...BundleCheck::DEVELOPMENT_ONLY);
});

test('every env key the bundle check forbids is removed by cleanup_env_keys', function () {
    $cleaned = config('nativephp.cleanup_env_keys');

    $uncovered = array_values(array_filter(
        BundleCheck::FORBIDDEN_ENV_KEYS,
        fn (string $key) => ! in_array($key, $cleaned, true) && ! Str::is($cleaned, $key),
    ));

    expect($uncovered)->toBe([]);
});

test('composer php:fetch leaves the PHP zip where the config says', function () {
    $fetch = json_decode(file_get_contents(base_path('composer.json')), true)['scripts']['php:fetch'];

    expect(collect($fetch)->filter(fn (string $command) => str_contains($command, 'bin/mac/')))
        ->not->toBeEmpty()
        ->and(last($fetch))->toEndWith(' '.config('nativephp.php_archive'))
        ->and(implode("\n", $fetch))->toContain(config('nativephp.php_archive').'.download');
});
