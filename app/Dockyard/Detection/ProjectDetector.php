<?php

namespace App\Dockyard\Detection;

/**
 * Detects the stack of a project folder by looking at its manifest files.
 * Only Laravel, WordPress and Vite are recognized; every other folder is
 * `unknown`. PHP comes first: a Laravel app that also ships a package.json
 * with Vite is reported as Laravel, not as a Vite project.
 */
final class ProjectDetector
{
    /** Statamic and other Laravel apps require it too: they count as Laravel. */
    private const LARAVEL_PACKAGE = 'laravel/framework';

    /**
     * Composer packages that install WordPress.
     */
    private const WORDPRESS_PACKAGES = ['johnpbloch/wordpress', 'roots/wordpress'];

    /**
     * Every file and folder a detector reads, relative to the project folder.
     * A detector that reads a new one adds it here, or changedSince() misses
     * its changes.
     */
    private const MANIFESTS = [
        'composer.json', 'composer.lock',
        'wp-config.php', 'wp-config-sample.php', 'wp-content', 'wp-includes/version.php',
        'package.json', 'tsconfig.json', '.nvmrc', '.node-version',
    ];

    /**
     * Whether detect() could give another stack for $path than it gave at
     * $timestamp: a manifest was written since, or the folder itself changed
     * (a manifest was added or removed). Only file times are read, so it is
     * cheap enough to ask on every render.
     *
     * A file dated in the future counts only once its time comes: until
     * then it would make every render detect the stack and save it again.
     */
    public function changedSince(string $path, int $timestamp): bool
    {
        $path = rtrim($path, '/');
        $now = now()->getTimestamp();

        // Long-lived processes, such as the supervisor, ask again and again.
        clearstatcache();

        foreach ([$path, ...$this->manifests($path)] as $file) {
            if (! file_exists($file)) {
                continue;
            }

            $modified = filemtime($file);

            // The same second counts: a write right after detecting it has
            // the time the stack was detected at.
            if ($modified >= $timestamp && $modified <= $now) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function manifests(string $path): array
    {
        return array_map(fn (string $file) => "{$path}/{$file}", self::MANIFESTS);
    }

    /**
     * The stack of the folder $path: Laravel or WordPress, then Vite. A
     * folder that is none of them is `unknown`.
     */
    public function detect(string $path): DetectedStack
    {
        $path = rtrim($path, '/');

        return $this->php($path)
            ?? $this->vite($path)
            ?? $this->make(Language::Unknown);
    }

    private function php(string $path): ?DetectedStack
    {
        $composer = $this->json("{$path}/composer.json");
        $runtime = $this->phpVersion($path);
        $node = $this->nodeVersion($path);

        if ($composer !== null) {
            $packages = $this->arrayOrEmpty($composer['require'] ?? null) + $this->arrayOrEmpty($composer['require-dev'] ?? null);

            if (isset($packages[self::LARAVEL_PACKAGE])) {
                $version = $this->lockedVersion($path, self::LARAVEL_PACKAGE) ?? $this->constraint($packages[self::LARAVEL_PACKAGE]);

                return $this->make(Language::Php, Framework::Laravel, $version, $runtime, $node, evidence: ['composer.json']);
            }

            foreach (self::WORDPRESS_PACKAGES as $package) {
                if (isset($packages[$package])) {
                    return $this->make(Language::Php, Framework::WordPress, runtime: $runtime, node: $node, evidence: ['composer.json']);
                }
            }
        }

        $wordpressFile = $this->wordpressFile($path);

        if ($wordpressFile !== null) {
            return $this->make(Language::Php, Framework::WordPress, $this->wordpressVersion($path), $runtime, $node, evidence: [$wordpressFile]);
        }

        return null;
    }

    /**
     * The first WordPress file or folder found in $path, or null.
     */
    private function wordpressFile(string $path): ?string
    {
        return match (true) {
            is_file("{$path}/wp-config.php") => 'wp-config.php',
            is_file("{$path}/wp-config-sample.php") => 'wp-config-sample.php',
            is_dir("{$path}/wp-content") => 'wp-content',
            default => null,
        };
    }

    /**
     * A package.json with `vite` among its dependencies, whatever library
     * it uses with it (Vue, React, Svelte…).
     */
    private function vite(string $path): ?DetectedStack
    {
        $package = $this->json("{$path}/package.json");
        $dependencies = $this->arrayOrEmpty($package['dependencies'] ?? null) + $this->arrayOrEmpty($package['devDependencies'] ?? null);

        if (! isset($dependencies['vite'])) {
            return null;
        }

        $isTypescript = is_file("{$path}/tsconfig.json") || isset($dependencies['typescript']);

        $node = $this->nodeVersion($path);

        return $this->make(
            $isTypescript ? Language::TypeScript : Language::JavaScript,
            Framework::Vite,
            $this->constraint($dependencies['vite']),
            $node,
            $node,
            evidence: ['package.json'],
        );
    }

    /**
     * The PHP version the project asks for: `require.php` of composer.json,
     * whatever framework it uses, if any, or the one its locked packages
     * need when it is newer. Composer locks packages for the PHP it runs
     * with, and those stop with an older one.
     */
    public function phpVersion(string $path): ?string
    {
        $path = rtrim($path, '/');
        $asked = $this->constraint($this->json("{$path}/composer.json")['require']['php'] ?? null);

        if ($asked === null) {
            return null;
        }

        foreach ($this->lockedPackages($path) as $package) {
            $needed = $this->lowest($this->arrayOrEmpty($package['require'] ?? null)['php'] ?? null);

            if ($needed !== null && version_compare($needed, $asked, '>')) {
                $asked = $needed;
            }
        }

        return $asked;
    }

    /**
     * The Node version the project asks for: `.nvmrc`, then `.node-version`,
     * then `engines.node` of package.json.
     */
    public function nodeVersion(string $path): ?string
    {
        $package = $this->json("{$path}/package.json");

        return $this->firstLine("{$path}/.nvmrc")
            ?? $this->firstLine("{$path}/.node-version")
            ?? $this->constraint($package['engines']['node'] ?? null);
    }

    /**
     * @param  list<string>  $evidence
     */
    private function make(
        Language $language,
        ?Framework $framework = null,
        ?string $version = null,
        ?string $runtime = null,
        ?string $node = null,
        array $evidence = [],
    ): DetectedStack {
        return new DetectedStack(
            language: $language->value,
            languageLabel: $language->label(),
            framework: $framework?->value,
            frameworkLabel: $framework?->label(),
            version: $version,
            runtimeVersion: $runtime,
            defaultPort: $framework?->port(),
            color: $framework?->color() ?? $language->color(),
            evidence: $evidence,
            nodeVersion: $node,
        );
    }

    /**
     * The installed version of a package, from composer.lock.
     */
    private function lockedVersion(string $path, string $package): ?string
    {
        foreach ($this->lockedPackages($path) as $entry) {
            if (($entry['name'] ?? null) !== $package) {
                continue;
            }

            $version = is_string($entry['version'] ?? null) ? ltrim($entry['version'], 'v') : '';

            return $version === '' ? null : $version;
        }

        return null;
    }

    /**
     * The packages of composer.lock, also the ones only for development.
     *
     * @return list<array<array-key, mixed>>
     */
    private function lockedPackages(string $path): array
    {
        $lock = $this->json("{$path}/composer.lock");
        $packages = [...$this->arrayOrEmpty($lock['packages'] ?? null), ...$this->arrayOrEmpty($lock['packages-dev'] ?? null)];

        return array_values(array_filter($packages, is_array(...)));
    }

    /**
     * $value when it is a JSON object or list, an empty array otherwise: a
     * manifest may hold any JSON under a key the detector reads.
     *
     * @return array<array-key, mixed>
     */
    private function arrayOrEmpty(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * The `$wp_version = '6.4.2';` line of wp-includes/version.php.
     */
    private function wordpressVersion(string $path): ?string
    {
        $content = $this->read("{$path}/wp-includes/version.php");

        if ($content === null) {
            return null;
        }

        return $this->firstMatch('/\$wp_version\s*=\s*\'([^\']+)\'/', $content);
    }

    /**
     * The first `major[.minor[.patch]]` in a version constraint: `^8.2` gives
     * 8.2 and `>=18.0.0 <21` gives 18.0.0.
     */
    private function constraint(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return $this->firstMatch('/(\d+(?:\.\d+){0,2})/', $value);
    }

    /**
     * The lowest version a constraint allows: `^7.4 || ^8.2` gives 7.4. Null
     * when one of its alternatives has no lower limit (`*`, `<9`).
     */
    private function lowest(mixed $constraint): ?string
    {
        if (! is_string($constraint)) {
            return null;
        }

        $lowest = null;

        foreach (preg_split('/\s*\|\|?\s*/', trim($constraint)) ?: [] as $alternative) {
            $version = preg_match('/^[<!]/', $alternative) === 1 ? null : $this->constraint($alternative);

            if ($version === null) {
                return null;
            }

            $lowest = $lowest === null || version_compare($version, $lowest, '<') ? $version : $lowest;
        }

        return $lowest;
    }

    /**
     * The first capture group of the pattern, or null when it does not match.
     */
    private function firstMatch(string $pattern, string $subject): ?string
    {
        if (! preg_match($pattern, $subject, $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * The decoded file: null when it does not exist, an empty array when it
     * is not valid JSON.
     *
     * @return array<string, mixed>|null
     */
    private function json(string $file): ?array
    {
        $content = $this->read($file);

        if ($content === null) {
            return null;
        }

        $data = json_decode($content, true);

        return is_array($data) ? $data : [];
    }

    private function firstLine(string $file): ?string
    {
        $content = $this->read($file);

        if ($content === null) {
            return null;
        }

        $line = trim(strtok($content, "\n") ?: '');

        return $line === '' ? null : $line;
    }

    private function read(string $file): ?string
    {
        if (! is_file($file) || ! is_readable($file)) {
            return null;
        }

        return (string) file_get_contents($file);
    }
}
