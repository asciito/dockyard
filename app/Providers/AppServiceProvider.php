<?php

namespace App\Providers;

use App\Desktop\Localization;
use App\Dockyard\Addons\AddonCompose;
use App\Dockyard\Addons\AddonLifecycle;
use App\Dockyard\Addons\Addons;
use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Certificates\LocalCa;
use App\Dockyard\Compose\ComposeFallbackReader;
use App\Dockyard\Compose\ComposeFiles;
use App\Dockyard\Compose\ComposeInspector;
use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Compose\ComposeTemplate;
use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Detection\ProjectDetector;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Docker\SharedDockerStatus;
use App\Dockyard\Dockyard;
use App\Dockyard\Environment\EnvironmentChecks;
use App\Dockyard\Host\Hardware;
use App\Dockyard\Host\Homebrew;
use App\Dockyard\Host\Host;
use App\Dockyard\Host\LoginItem;
use App\Dockyard\Operations\OperationLog;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationStore;
use App\Dockyard\Projects\ProjectLocator;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Router\ErrorPages;
use App\Dockyard\Router\Router;
use App\Dockyard\Router\RouterStack;
use App\Dockyard\Runtime\ColimaBinary;
use App\Dockyard\Runtime\ContainerRuntime;
use App\Dockyard\Runtime\DockerContext;
use App\Dockyard\Runtime\ExternalDocker;
use App\Dockyard\Runtime\ManagedColima;
use App\Dockyard\Runtime\Runtimes;
use App\Dockyard\Settings;
use App\Dockyard\Sharing\NgrokToken;
use App\Dockyard\Sharing\ShareGateway;
use App\Dockyard\Sharing\Tunnel;
use App\Dockyard\Support\AppKey;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Stubs;
use App\Dockyard\Support\Warnings;
use App\Dockyard\Tools\ProjectTools;
use App\Dockyard\Tools\ToolRunner;
use App\Livewire\ActionFailures;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->useInstallationKey();

        $this->app->singleton(Paths::class, fn () => new Paths(HomeDirectory::dockyard()));

        $this->app->singleton(Stubs::class, fn ($app) => new Stubs($app->make(Paths::class), base_path('stubs')));

        $this->app->singleton(DockyardDatabase::class, fn ($app) => new DockyardDatabase(
            paths: $app->make(Paths::class),
            databases: $app->make('db'),
            factory: $app->make('db.factory'),
            migrator: $app->make('migrator'),
            files: $app->make('files'),
            migrations: database_path('migrations/dockyard'),
        ));

        $this->app->singleton(Settings::class, fn ($app) => new Settings($app->make(Paths::class), config('dockyard.defaults')));

        // The windows read what Docker runs from the supervisor; commands ask Docker.
        $this->app->singleton(Docker::class, fn ($app) => new Docker(
            binary: config('dockyard.docker_binary'),
            searchPaths: config('dockyard.search_paths'),
            shared: $app->runningInConsole() ? null : $app->make(SharedDockerStatus::class),
            runtime: fn () => $app->make(ContainerRuntime::class),
        ));

        $this->registerContainerRuntime();

        $this->app->singleton(ComposeInspector::class, fn ($app) => new ComposeInspector(config('dockyard.network'), $app->make(ComposeFiles::class), $app->make(ComposeFallbackReader::class)));

        $this->app->singleton(ComposeOverride::class, fn () => new ComposeOverride(config('dockyard.network')));

        $this->app->singleton(ComposeTemplate::class, fn ($app) => new ComposeTemplate($app->make(Stubs::class), config('dockyard.compose_images'), config('dockyard.laravel_node'), config('dockyard.network')));

        $this->app->singleton(ToolRunner::class, fn ($app) => new ToolRunner(
            $app->make(ProjectLocator::class),
            $app->make(ProjectDetector::class),
            $app->make(Docker::class),
            $app->make(Paths::class),
            $app->make(ProjectTools::class),
            config('dockyard.tool_images.php'),
            config('dockyard.compose_images.node'),
            config('dockyard.laravel_node'),
            config('dockyard.network'),
        ));

        $this->app->singleton(CaddyConfig::class);

        $this->app->singleton(Addons::class);
        $this->app->when([AddonCompose::class, AddonLifecycle::class])->needs('$network')->giveConfig('dockyard.network');

        $this->app->singleton(Router::class);
        $this->app->when(RouterStack::class)->needs('$network')->giveConfig('dockyard.network');
        $this->app->when(RouterStack::class)->needs('$composeProject')->giveConfig('dockyard.router_compose_project');
        $this->app->when(RouterStack::class)->needs('$containers')->giveConfig('dockyard.containers');
        $this->app->when(RouterStack::class)->needs('$images')->giveConfig('dockyard.images');
        $this->app->bind(ErrorPages::class, fn ($app) => new ErrorPages(
            paths: $app->make(Paths::class),
            locale: fn () => $app->make(Localization::class)->current(),
        ));

        $this->app->singleton(Certificates::class, fn ($app) => new Certificates(
            paths: $app->make(Paths::class),
            caddy: $app->make(CaddyConfig::class),
            binary: config('dockyard.mkcert_binary'),
            searchPaths: config('dockyard.search_paths'),
        ));

        $this->app->when(ShareGateway::class)->needs('$network')->giveConfig('dockyard.network');
        $this->app->when(ShareGateway::class)->needs('$image')->giveConfig('dockyard.images.nginx');
        $this->app->when(Tunnel::class)->needs('$searchPaths')->giveConfig('dockyard.tunnels.search_paths');
        $this->app->when(NgrokToken::class)->needs('$userConfig')->give(fn () => HomeDirectory::expand(config('dockyard.tunnels.ngrok_config')));

        $this->app->scoped(Dockyard::class);
        $this->app->scoped(Warnings::class);

        $this->app->singleton(Operations::class, fn ($app) => new Operations(
            $app->make(Paths::class),
            $app->make(Host::class),
            $app->make(OperationStore::class),
            $app->make(OperationLog::class),
            PHP_BINARY,
            base_path('artisan'),
        ));
    }

    public function boot(): void
    {
        // The registry's connection opens the file of the Dockyard home in use
        // when it first connects, not the one at boot: tests change the home.
        $this->app->make('db')->extend(
            DockyardDatabase::CONNECTION,
            fn (array $config, string $name) => $this->app->make(DockyardDatabase::class)->connect($config, $name),
        );

        // A failed action shows a toast in its window instead of Livewire's error dialog.
        (new ActionFailures)->register();
    }

    /**
     * The Docker Dockyard uses: the user's or its own machine, as the mode
     * saved in config.json says each time it is asked.
     */
    private function registerContainerRuntime(): void
    {
        $this->app->singleton(Hardware::class);

        // The docker CLI's own variables, read from this process's environment the first time
        // docker runs (not config: no config file sets them).
        $this->app->singleton(DockerContext::class, fn () => new DockerContext(
            userHome: HomeDirectory::user(),
            environment: array_filter([
                'DOCKER_HOST' => getenv('DOCKER_HOST') ?: null,
                'DOCKER_CONTEXT' => getenv('DOCKER_CONTEXT') ?: null,
                'DOCKER_CONFIG' => getenv('DOCKER_CONFIG') ?: null,
            ]),
        ));

        $this->app->bind(ColimaBinary::class, fn () => new ColimaBinary(
            configured: config('dockyard.machine.colima_binary'),
            searchPaths: config('dockyard.search_paths'),
        ));

        // Its own docker client, always on the user's Docker: the shared one follows the mode in use,
        // and the status the supervisor publishes is of that one, so this client reads none.
        $this->app->singleton(ExternalDocker::class, fn ($app) => new ExternalDocker(
            docker: new Docker(
                binary: config('dockyard.docker_binary'),
                searchPaths: config('dockyard.search_paths'),
                runtime: fn () => $app->make(ExternalDocker::class),
            ),
            context: $app->make(DockerContext::class),
            host: $app->make(Host::class),
            colima: $app->make(ColimaBinary::class),
            searchPaths: config('dockyard.search_paths'),
        ));

        $this->app->singleton(ManagedColima::class, fn ($app) => new ManagedColima(
            paths: $app->make(Paths::class),
            settings: $app->make(Settings::class),
            hardware: $app->make(Hardware::class),
            binary: $app->make(ColimaBinary::class),
            profile: config('dockyard.machine.profile'),
            searchPaths: config('dockyard.search_paths'),
            pluginPaths: config('dockyard.machine.plugin_paths'),
        ));

        $this->app->singleton(Homebrew::class, fn ($app) => new Homebrew(
            paths: $app->make(Paths::class),
            host: $app->make(Host::class),
            prefix: config('dockyard.homebrew.prefix'),
            latestRelease: config('dockyard.homebrew.latest_release'),
        ));

        $this->app->bind(EnvironmentChecks::class, fn ($app) => new EnvironmentChecks(
            settings: $app->make(Settings::class),
            paths: $app->make(Paths::class),
            docker: $app->make(Docker::class),
            runtimes: $app->make(Runtimes::class),
            homebrew: $app->make(Homebrew::class),
            router: $app->make(Router::class),
            ca: $app->make(LocalCa::class),
            host: $app->make(Host::class),
            cliPath: config('dockyard.cli_path'),
        ));

        $this->app->singleton(LoginItem::class, fn ($app) => new LoginItem(
            host: $app->make(Host::class),
            launchAgents: HomeDirectory::user().'/Library/LaunchAgents',
            label: config('nativephp.app_id').'.login',
            basePath: base_path(),
            launchedAtLogin: LoginItem::variableIsSet(),
        ));

        $this->app->singleton(Runtimes::class);
        $this->app->bind(ContainerRuntime::class, fn ($app) => $app->make(Runtimes::class)->current());
    }

    /**
     * The bundle carries no APP_KEY (it leaves with cleanup_env_keys), so the
     * app and the CLI use the key of this installation, kept in the Dockyard
     * home. It is set while registering, before anything encrypts. A key in
     * the `.env` (while developing, in CI) is kept. key:generate is left
     * alone: it refuses to write the `.env` key while one is already loaded.
     */
    private function useInstallationKey(): void
    {
        if ($this->app->runningConsoleCommand('key:generate')) {
            return;
        }

        if (blank(config('app.key'))) {
            config(['app.key' => AppKey::load((new Paths(HomeDirectory::dockyard()))->appKey())]);
        }
    }
}
