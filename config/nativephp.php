<?php

use App\Providers\NativeAppServiceProvider;

return [
    /**
     * The version of your app.
     * It is used to determine if the app needs to be updated.
     * Increment this value every time you release a new version of your app.
     */
    'version' => env('NATIVEPHP_APP_VERSION', '0.2.0'),

    /**
     * The ID of your application. This should be a unique identifier
     * usually in the form of a reverse domain name.
     * For example: com.nativephp.app
     */
    'app_id' => env('NATIVEPHP_APP_ID', 'mx.aydev.dockyard'),

    /**
     * If your application allows deep linking, you can specify the scheme
     * to use here. This is the scheme that will be used to open your
     * application from within other applications.
     * For example: "nativephp"
     *
     * This would allow you to open your application using a URL like:
     * nativephp://some/path
     */
    'deeplink_scheme' => env('NATIVEPHP_DEEPLINK_SCHEME'),

    /**
     * The author of your application.
     */
    'author' => env('NATIVEPHP_APP_AUTHOR', 'asciito'),

    /**
     * The copyright notice for your application.
     */
    'copyright' => env('NATIVEPHP_APP_COPYRIGHT', 'Copyright © 2026 asciito'),

    /**
     * The description of your application.
     */
    'description' => env('NATIVEPHP_APP_DESCRIPTION', 'Local Docker projects behind Caddy with trusted HTTPS'),

    /**
     * The Website of your application.
     */
    'website' => env('NATIVEPHP_APP_WEBSITE', 'https://github.com/asciito/dockyard'),

    /**
     * The repository information used by electron-builder when publishing.
     * Only needed when electron-builder cannot detect it from .git/config.
     */
    'repository' => [
        'type' => env('NATIVEPHP_REPOSITORY_TYPE', 'git'),
        'url' => env('NATIVEPHP_REPOSITORY_URL'),
    ],

    /**
     * The default service provider for your application. This provider
     * takes care of bootstrapping your application and configuring
     * any global hotkeys, menus, windows, etc.
     */
    'provider' => NativeAppServiceProvider::class,

    /**
     * A list of environment keys that should be removed from the
     * .env file when the application is bundled for production.
     * You may use wildcards to match multiple keys.
     */
    'cleanup_env_keys' => [
        'AWS_*',
        'GITHUB_*',
        '*_SECRET',
        'NATIVEPHP_UPDATER_PATH',
        'NATIVEPHP_APPLE_*',
        // Dockyard. Each installation creates its own APP_KEY (App\Dockyard\Support\AppKey).
        'APP_KEY',
        'APP_PREVIOUS_KEYS',
        '*_TOKEN',
        '*_PASSWORD',
        '*_API_KEY',
        '*_ACCESS_KEY*',
        'DOCKYARD_*',
        // Without them the bundle runs in production and without debug
        // (config/app.php), whatever the developer's .env says.
        'APP_ENV',
        'APP_DEBUG',
    ],

    /**
     * A list of files and folders that should be removed from the
     * final app before it is bundled for production.
     * You may use glob / wildcard patterns here.
     */
    'cleanup_exclude_files' => [
        'build',
        'temp',
        'content',
        'node_modules',
        '*/tests',
        // Dockyard: what is not read at run time. Documentation in both
        // languages, tests, agent and editor files, and the sources the
        // compiled interface in public/build comes from. stubs/,
        // resources/router and resources/shell are used at run time.
        // tests/Feature/Console/BundleExcludesTest.php keeps this list and
        // App\Console\BundleCheck in step.
        'docs',
        'tests',
        // PHP binaries the build reads through NATIVEPHP_PHP_BINARY_PATH.
        'bin',
        '.claude',
        '.githooks',
        '.github',
        '.phpunit.cache',
        '.editorconfig',
        '.gitattributes',
        '.gitignore',
        '.npmrc',
        '.env.example',
        'package.json',
        'package-lock.json',
        'vite.config.js',
        'phpstan.neon',
        'phpstan-baseline.neon',
        'CLAUDE.md',
        'README.md',
        'CONTRIBUTING.md',
        'SECURITY.md',
        'boost.json',
        '.mcp.json',
        'phpunit.xml',
        '.phpunit.result.cache',
        'pint.json',
        'eslint.config.js',
        '.prettierrc.json',
        '.prettierignore',
        'auth.json',
        'AGENTS.md',
        '.ai',
        // Ignored by git, but the build copies them from the disk.
        '.idea',
        '.vscode',
        '.zed',
        '.nova',
        '.cursor',
        '.codex',
        '.agents',
        '.phpactor.json',
        '_ide_helper.php',
        '.env.backup',
        '.env.production',
        '.DS_Store',
        'Thumbs.db',
        'Homestead.json',
        'Homestead.yaml',
        '*.log',
        // Only @vite() names them, as keys of the manifest.
        'resources/css',
        'resources/js',
        // What postbuild uses to make the DMG.
        'resources/dmg',
        // Only for development: the factories of the tests, the build and
        // docs tooling, and the component gallery, whose route exists only
        // in local and testing.
        'database/factories',
        'app/Console/BundleCheck.php',
        'app/Console/CommandTable.php',
        'app/Livewire/Gallery.php',
        'resources/views/livewire/gallery.blade.php',
        'resources/views/livewire/gallery',
        'resources/views/layouts/gallery.blade.php',
        'nativephp',
        'database/*.sqlite',
        'storage/logs/*',
        // Left by a running Vite dev server: the app would ask it for its interface.
        'public/hot',
        '.php-version',
    ],

    /**
     * The NativePHP updater configuration.
     * Dockyard: updates come from the releases of the GitHub repository,
     * tagged v<version>. macOS only updates a signed app, so the updater
     * stays off until the app is signed and notarized
     * (docs/guias/empaquetado.md): turned on before that, it would download
     * every release and then fail to install it.
     */
    'updater' => [
        /**
         * Whether or not the updater is enabled. Please note that the
         * updater will only work when your application is bundled
         * for production.
         */
        'enabled' => env('NATIVEPHP_UPDATER_ENABLED', false),

        /**
         * Whether an available update is downloaded automatically. Set this
         * to false to only check for updates on startup, then call
         * AutoUpdater::downloadUpdate() once the user agrees.
         */
        'auto_download' => env('NATIVEPHP_UPDATER_AUTO_DOWNLOAD', true),

        /**
         * Whether a downloaded update should be installed automatically
         * when the application quits.
         */
        'auto_install_on_app_quit' => env('NATIVEPHP_AUTO_INSTALL_ON_APP_QUIT', true),

        /**
         * The updater provider to use. Dockyard publishes only to GitHub.
         */
        'default' => 'github',

        'providers' => [
            'github' => [
                'driver' => 'github',
                'owner' => 'asciito',
                'repo' => 'dockyard',
                // Only to upload a release with native:publish; never bundled (cleanup_env_keys).
                'token' => env('GITHUB_TOKEN'),
                'vPrefixedTagName' => true,
                'private' => false,
                'channel' => 'latest',
                'releaseType' => 'draft',
            ],
        ],
    ],

    /**
     * The queue workers that get auto-started on your application start.
     * Dockyard uses no queues (slow work runs through Operations), so none.
     */
    'queue_workers' => [],

    /**
     * Define your own scripts to run before and after the build process.
     * Dockyard: php:fetch downloads and checks the PHP the app bundles (with
     * posix and pcntl), the one NATIVEPHP_PHP_BINARY_PATH points to. The
     * interface is then built from a clean install of the lockfile, so the
     * bundle never ships whatever public/build was left by hand. The build
     * itself installs Composer without dev dependencies.
     */
    'prebuild' => [
        // cleanup_exclude_files only matches .DS_Store at the top.
        'find . -path ./vendor -prune -o -path ./node_modules -prune -o -path ./nativephp -prune -o -path ./.git -prune -o -name .DS_Store -type f -exec rm -f {} +',
        'composer php:fetch',
        'npm ci --ignore-scripts',
        'npm run build',
    ],

    'postbuild' => [
        // Replaces electron-builder's DMG with one that has Dockyard's
        // background and the app next to Applications (needs dmgbuild).
        'sh resources/dmg/build.sh',
    ],

    /**
     * Dockyard: where `composer php:fetch` leaves the bundled PHP, relative to
     * the project root. `bundle:check` reads it from here; `composer.json`
     * cannot read config, so php:fetch repeats the whole path, and a test
     * checks that the two agree.
     */
    'php_archive' => 'bin/mac/arm64/php-8.5.zip',

    /**
     * Custom PHP binary path.
     */
    'binary_path' => env('NATIVEPHP_PHP_BINARY_PATH', null),
];
