<?php

namespace App\Console;

use Dotenv\Dotenv;
use FilesystemIterator;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use ZipArchive;

/**
 * What a desktop build put in the app, checked against what may go in it:
 * only what Laravel needs at run time, a `.env` without secrets nor the
 * development switches, the compiled interface, the production Composer
 * dependencies and the PHP `composer php:fetch` downloaded.
 *
 * It reads the `build` folder of the packaged app: `app/` is the Laravel
 * app and `php/php` the PHP that runs it.
 */
final class BundleCheck
{
    /** What may sit at the top of the bundled app. */
    public const ALLOWED_AT_THE_TOP = [
        '.env',
        'LICENSE',
        'app',
        'artisan',
        'bootstrap',
        'composer.json',
        'composer.lock',
        'config',
        'database',
        'lang',
        'public',
        'resources',
        'routes',
        'stubs',
        'storage',
        'vendor',
    ];

    /**
     * What sits inside an allowed folder but is only for development, so
     * cleanup_exclude_files leaves it out.
     */
    public const DEVELOPMENT_ONLY = [
        'resources/css',
        'resources/js',
        'resources/dmg',
        'database/factories',
        'app/Console/BundleCheck.php',
        'app/Console/CommandTable.php',
        'app/Livewire/Gallery.php',
        'resources/views/livewire/gallery.blade.php',
        'resources/views/livewire/gallery',
        'resources/views/layouts/gallery.blade.php',
    ];

    /** Files the Finder or Windows leave in any folder. */
    private const SYSTEM_LITTER = ['.DS_Store', 'Thumbs.db'];

    /** Empty files that keep a folder in place: from git and from NativePHP. */
    private const PLACEHOLDERS = ['.gitignore', '_native.json'];

    /**
     * Keys the bundled `.env` must not carry: secrets, the development
     * switches (without them the app runs in production and without debug)
     * and the browser panel. `cleanup_env_keys` removes them all.
     */
    public const FORBIDDEN_ENV_KEYS = [
        'APP_KEY',
        'APP_PREVIOUS_KEYS',
        'APP_ENV',
        'APP_DEBUG',
        'DOCKYARD_*',
        'AWS_*',
        'GITHUB_*',
        'NATIVEPHP_APPLE_*',
        '*_TOKEN',
        '*_PASSWORD',
        '*_SECRET',
        '*_API_KEY',
        '*_ACCESS_KEY*',
    ];

    /** The name of the PHP binary inside the archive `php:fetch` downloads. */
    private const PHP_IN_ARCHIVE = 'php';

    /**
     * @param  string  $buildPath  The `build` folder of the packaged app.
     * @param  string  $phpArchive  The zip `composer php:fetch` left in `bin/`.
     */
    public function __construct(
        private readonly string $buildPath,
        private readonly string $phpArchive,
    ) {}

    /**
     * Everything wrong with the bundle, one sentence each; empty when it
     * holds only what it should.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return [
            ...$this->unexpectedEntries(),
            ...$this->developmentFiles(),
            ...$this->systemLitter(),
            ...$this->leftoverState(),
            ...$this->missingInterface(),
            ...$this->developmentDependencies(),
            ...$this->environmentProblems(),
            ...$this->phpProblems(),
        ];
    }

    /**
     * Files and folders at the top of the app that it does not need:
     * documentation, tests and development tooling.
     *
     * @return list<string>
     */
    private function unexpectedEntries(): array
    {
        $entries = array_diff((array) scandir($this->appPath()), ['.', '..'], self::ALLOWED_AT_THE_TOP);

        return array_values(array_map(
            fn (string $entry) => "{$entry} should not be in the bundle.",
            $entries,
        ));
    }

    /**
     * Files of an allowed folder that only development uses.
     *
     * @return list<string>
     */
    private function developmentFiles(): array
    {
        return array_values(array_map(
            fn (string $path) => "{$path} should not be in the bundle: it is only for development.",
            array_filter(self::DEVELOPMENT_ONLY, fn (string $path) => file_exists($this->appPath($path))),
        ));
    }

    /**
     * Files the Finder or Windows left in the folders of the app, outside
     * vendor/; at the top, unexpectedEntries() reports them.
     *
     * @return list<string>
     */
    private function systemLitter(): array
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->appPath(), FilesystemIterator::SKIP_DOTS));
        $problems = [];

        foreach ($files as $file) {
            $path = $this->relativeToApp($file);

            if (in_array($file->getFilename(), self::SYSTEM_LITTER, true) && str_contains($path, '/') && ! str_starts_with($path, 'vendor/')) {
                $problems[] = "{$path} should not be in the bundle.";
            }
        }

        sort($problems);

        return $problems;
    }

    /**
     * State the development machine left behind: the Vite dev server file,
     * local SQLite databases, logs, compiled views, sessions and cache.
     *
     * @return list<string>
     */
    private function leftoverState(): array
    {
        $problems = [];

        if (file_exists($this->appPath('public/hot'))) {
            $problems[] = 'public/hot should not be in the bundle: the app would ask the Vite dev server for its interface.';
        }

        foreach ((array) glob($this->appPath('database/*.sqlite*')) as $database) {
            $problems[] = 'database/'.basename((string) $database).' should not be in the bundle.';
        }

        foreach ($this->filesIn('storage') as $file) {
            if (! in_array($file->getFilename(), self::PLACEHOLDERS, true)) {
                $problems[] = $this->relativeToApp($file).' should not be in the bundle.';
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function missingInterface(): array
    {
        if (file_exists($this->appPath('public/build/manifest.json'))) {
            return [];
        }

        return ['public/build/manifest.json is missing: the interface was not built.'];
    }

    /**
     * @return list<string>
     */
    private function developmentDependencies(): array
    {
        $installed = $this->appPath('vendor/composer/installed.json');

        if (! file_exists($installed)) {
            return ['vendor/composer/installed.json is missing: the Composer dependencies were not installed.'];
        }

        /** @var array{dev?: bool, dev-package-names?: list<string>} $packages */
        $packages = json_decode((string) file_get_contents($installed), true);

        if (($packages['dev'] ?? true) || ($packages['dev-package-names'] ?? []) !== []) {
            return ['vendor/ holds the Composer development dependencies.'];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function environmentProblems(): array
    {
        $environment = $this->appPath('.env');

        if (! file_exists($environment)) {
            return [];
        }

        $keys = array_keys(Dotenv::parse((string) file_get_contents($environment)));

        $forbidden = array_filter($keys, fn (string $key) => Str::is(self::FORBIDDEN_ENV_KEYS, $key));

        return array_values(array_map(
            fn (string $key) => ".env sets {$key}: add it to cleanup_env_keys.",
            $forbidden,
        ));
    }

    /**
     * The bundled PHP must be, byte for byte, the one `php:fetch` checked.
     *
     * @return list<string>
     */
    private function phpProblems(): array
    {
        $php = $this->buildPath.'/php/php';

        if (! file_exists($php)) {
            return ['php/php is missing: the bundle has no PHP.'];
        }

        if (! file_exists($this->phpArchive)) {
            return ["{$this->phpArchive} is missing: run composer php:fetch to compare the bundled PHP with it."];
        }

        if (hash_file('sha256', $php) !== $this->hashInArchive()) {
            return ['php/php is not the PHP that composer php:fetch downloaded: the build used another one.'];
        }

        return [];
    }

    private function hashInArchive(): ?string
    {
        $archive = new ZipArchive;

        if ($archive->open($this->phpArchive, ZipArchive::RDONLY) !== true) {
            return null;
        }

        $stream = $archive->getStream(self::PHP_IN_ARCHIVE);

        if ($stream === false) {
            $archive->close();

            return null;
        }

        $context = hash_init('sha256');
        hash_update_stream($context, $stream);
        fclose($stream);
        $archive->close();

        return hash_final($context);
    }

    /**
     * Every file under a folder of the app, hidden ones included.
     *
     * @return list<SplFileInfo>
     */
    private function filesIn(string $folder): array
    {
        $path = $this->appPath($folder);

        if (! is_dir($path)) {
            return [];
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

        return array_values(array_filter(
            iterator_to_array($files, false),
            fn (SplFileInfo $file) => $file->isFile(),
        ));
    }

    private function relativeToApp(SplFileInfo $file): string
    {
        return Str::after($file->getPathname(), $this->appPath().'/');
    }

    private function appPath(string $path = ''): string
    {
        return rtrim($this->buildPath.'/app/'.$path, '/');
    }
}
