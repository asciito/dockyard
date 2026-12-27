<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dockyard home
    |--------------------------------------------------------------------------
    |
    | Everything Dockyard manages lives here: the project registry, the router
    | stack (Caddy, certificates), logs and settings. Both the desktop app and
    | the `dockyard` CLI read and write this directory, so it is the single
    | source of truth. When empty it is `~/.dockyard`, resolved at runtime by
    | App\Dockyard\Support\HomeDirectory (never a shared folder like /tmp).
    |
    */

    'home' => env('DOCKYARD_HOME'),

    /*
    | Name of the external Docker network shared by the router and every
    | project. Projects must attach their web container to it.
    */
    'network' => env('DOCKYARD_NETWORK', 'dockyard'),

    /*
    | Compose project name used for the router stack.
    */
    'router_compose_project' => 'dockyard',

    'containers' => [
        'caddy' => 'dockyard-caddy',
    ],

    /*
    | Names no project or add-on may take, because Dockyard uses them itself.
    | The app, the CLI and the router's "not registered" page read this list.
    | Add names as slugs (lowercase letters, digits and inner hyphens); do not
    | remove the ones below, each one is used:
    |   dockyard     the router's Compose project and the shared network
    |   localhost    the domain every project lives under
    | Any name that starts with the prefix is reserved too: add-on Compose
    | projects, containers and volumes are named with it.
    */
    'reserved' => [
        'names' => ['dockyard', 'localhost'],
        'prefix' => 'dockyard-',
    ],

    /*
    | Images of the router and its helper containers, pinned to an exact
    | version so a new release never changes what runs without an update of
    | Dockyard. To upgrade one, change it here. `node` is the base of the
    | thumbnails image, which needs a Debian one: Playwright has no Chromium
    | for Alpine. Playwright's version is not here: it is pinned in
    | resources/router/snapshot/package.json, and it installs its own browser.
    | `nginx` is the gateway of a shared project (stubs/share).
    */
    'images' => [
        'caddy' => 'caddy:2.11.9-alpine',
        'nginx' => 'nginx:1.30.9-alpine',
        'node' => 'node:24.23.0-slim',
    ],

    /*
    | Versions each add-on offers, the first one the default, pinned for the
    | same reason: one exact version per series (8.4, 17…). Add-ons created
    | with a series tag move to its exact version (Addons::sync()), so a new
    | exact version has to stay in the same series to keep reading the data.
    */
    'addon_versions' => [
        'mysql' => ['8.4.13', '9.7.4', '8.0.46'],
        'mariadb' => ['11.8.10', '10.11.20'],
        'postgres' => ['17.12', '16.16', '15.20'],
        'redis' => ['7.4.12', '8.12.0'],
        'rustfs' => ['1.0.7'],
        'mailpit' => ['v1.34.1'],
    ],

    /*
    | Images of the compose drafts for folders without one, pinned too: only
    | Laravel, WordPress and Vite get a draft. A draft becomes the user's file
    | once saved and Dockyard never rewrites it, so a new version here only
    | reaches new drafts. PHP and Node get the image of the series the project
    | asks for (composer.json, .nvmrc…) and the first one when it is not
    | listed: only series that still get fixes are listed. The stubs add
    | `-alpine` to the PHP image, so each tag needs its Alpine variant; one the
    | user edited before keeps the Debian image its apt lines count on.
    */
    'compose_images' => [
        'php' => [
            '8.4' => 'serversideup/php:8.4.28-fpm-nginx',
            '8.5' => 'serversideup/php:8.5.13-fpm-nginx',
            '8.3' => 'serversideup/php:8.3.37-fpm-nginx',
            '8.2' => 'serversideup/php:8.2.36-fpm-nginx',
        ],
        'wordpress' => 'wordpress:7.1.5-php8.3-apache',
        'node' => [
            '22' => 'node:22.23.5-alpine',
            '24' => 'node:24.23.0-alpine',
            '26' => 'node:26.14.0-alpine',
        ],
    ],

    /*
    | The Node series of the Vite service in the draft of a Laravel project
    | that does not ask for one (.nvmrc, .node-version, engines.node), by its
    | major version of Laravel: the Node LTS when that version came out, the
    | one its lock file was made with. A series no longer in compose_images
    | gets the default; a Laravel newer than every row gets the newest row,
    | so add one with each new version of Laravel.
    */
    'laravel_node' => [
        '13' => '24',
        '12' => '22',
        '11' => '20',
        '10' => '18',
    ],

    /*
    | Images of the utility tools (`dockyard composer`, `node`, `npm`, `npx`),
    | run in a container that is removed when they end. Composer runs in the
    | CLI variant of the PHP images, on Alpine (177 MB; 821 on Debian), by
    | series, the first one the default; Node, npm and npx in the Node images
    | of compose_images.
    */
    'tool_images' => [
        'php' => [
            '8.4' => 'serversideup/php:8.4.28-cli-alpine',
            '8.5' => 'serversideup/php:8.5.13-cli-alpine',
            '8.3' => 'serversideup/php:8.3.37-cli-alpine',
            '8.2' => 'serversideup/php:8.2.36-cli-alpine',
        ],
    ],

    /*
    | Explicit docker binary. When null, common install locations are searched
    | (the desktop app does not inherit your shell PATH).
    */
    'docker_binary' => env('DOCKYARD_DOCKER_BINARY'),

    /*
    | Explicit mkcert binary, which issues the certificates. When null, it is
    | looked up in the search paths, like docker.
    */
    'mkcert_binary' => env('DOCKYARD_MKCERT_BINARY'),

    'search_paths' => [
        '/opt/homebrew/bin',
        '/usr/local/bin',
        '/usr/bin',
        '/Applications/Docker.app/Contents/Resources/bin',
        '/Applications/OrbStack.app/Contents/MacOS/xbin',
    ],

    /*
    | The Dockyard machine (managed mode, when the user has no Docker that
    | works): a Colima profile of its own, with its state in the Dockyard
    | home. Colima is looked up like docker, in the search paths. Homebrew
    | installs the docker plugins where docker does not look by default, so
    | its own config lists them.
    */
    'machine' => [
        'colima_binary' => env('DOCKYARD_COLIMA_BINARY'),
        'profile' => 'dockyard',
        'plugin_paths' => [
            '/opt/homebrew/lib/docker/cli-plugins',
        ],
    ],

    /*
    | Homebrew, which installs the tools of the Dockyard machine and mkcert,
    | in its folder on Apple silicon. Dockyard installs it from the
    | Homebrew.pkg of its latest release, found through the GitHub API.
    */
    'homebrew' => [
        'prefix' => '/opt/homebrew',
        'latest_release' => 'https://api.github.com/repos/Homebrew/brew/releases/latest',
    ],

    /*
    | The programs that share a project on the internet (cloudflared, ngrok):
    | where they are looked up, and where ngrok keeps its own configuration,
    | whose authtoken serves when the user gave Dockyard none.
    */
    'tunnels' => [
        'search_paths' => ['/opt/homebrew/bin', '/usr/local/bin'],
        'ngrok_config' => '~/Library/Application Support/ngrok/ngrok.yml',
    ],

    /*
    | The launch: when Docker does not answer as Dockyard opens, it is opened
    | and waited for, this many seconds at most. A Colima is waited for by its
    | own `colima start`, which returns once Docker answers.
    */
    'launch' => [
        'docker_timeout' => 120,
    ],

    /*
    | Where the command of the chosen editor (`code`, `zed`…) is looked up
    | before falling back to its macOS application.
    */
    'editor_paths' => [
        '/opt/homebrew/bin',
        '/usr/local/bin',
        '/usr/bin',
        '/bin',
    ],

    /*
    | Where the editor, the terminal and the database client are looked for,
    | to choose the first one installed when the user has not chosen one.
    | `~` is the user's home. Setapp installs its apps in its own folder.
    */
    'application_paths' => [
        '~/Applications',
        '/Applications',
        '/Applications/Setapp',
        '/Applications/Utilities',
        '/System/Applications/Utilities',
    ],

    /*
    | Where `dockyard:install-cli` places the CLI. /usr/bin is protected by
    | System Integrity Protection on macOS, so /usr/local/bin is used instead.
    */
    'cli_path' => env('DOCKYARD_CLI_PATH', '/usr/local/bin/dockyard'),

    /*
    | Open the panel in a regular browser while developing, through the link
    | `native:run` writes to the log on every launch (App\Desktop\BrowserPanel).
    | Only in the local environment; DOCKYARD_* keys never reach the bundle.
    */
    'browser_panel' => (bool) env('DOCKYARD_BROWSER_PANEL', false),

    /*
    | Default values for user-editable settings (stored in <home>/config.json).
    */
    'defaults' => [
        'http_port' => 80,
        'https_port' => 443,
        'start_router_on_launch' => true,
        'teardown_on_quit' => true,
        'https_by_default' => true,
        // Publish the router on every interface, so other devices on the network reach the sites.
        'expose_to_network' => false,
        // The editor, terminal and database client; null: the first installed.
        'editor' => null,
        'terminal' => null,
        'database_client' => null,
        // Minutes between automatic thumbnails of reachable sites; 0 disables them.
        'thumbnail_interval' => 10,
        // Language of the interface: auto (the system's), es or en.
        'locale' => 'auto',
        // Whose Docker Dockyard uses: external (the user's) or managed (its own Colima machine).
        // Only creating or deleting the machine changes it, never the settings form.
        'runtime' => 'external',
        // The Dockyard machine: cpu, memory and disk (GB) and mounts. Null until it is created.
        'machine' => null,
        // When the setup assistant was completed (ISO 8601). Null until then: the window opens it.
        'onboarding_completed_at' => null,
    ],

];
