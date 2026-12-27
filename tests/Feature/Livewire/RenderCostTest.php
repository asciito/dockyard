<?php

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Settings as DockyardSettings;
use App\Dockyard\Support\Paths;
use App\Livewire\Addons\Index as AddonsIndex;
use App\Livewire\Addons\Manage;
use App\Livewire\Addons\Manage\Connection;
use App\Livewire\Addons\Manage\Databases;
use App\Livewire\Addons\Manage\Settings as AddonSettings;
use App\Livewire\LaunchLayer;
use App\Livewire\MenuBar\Panel;
use App\Livewire\Projects\Index as ProjectsIndex;
use App\Livewire\Projects\Show;
use App\Livewire\Projects\Show\Activity;
use App\Livewire\Projects\Show\Caddy;
use App\Livewire\Projects\Show\Compose;
use App\Livewire\Projects\Show\Overview;
use App\Livewire\Projects\Show\Services;
use App\Livewire\RouterStatus;
use App\Livewire\Settings\ContainerRuntime;
use App\Livewire\Settings\Environment;
use App\Livewire\Settings\LeftoverVolumes;
use App\Livewire\Settings\Maintenance;
use Illuminate\Container\Container;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\FileOpenCounter;

/*
|--------------------------------------------------------------------------
| What a poll costs
|--------------------------------------------------------------------------
|
| Every screen re-renders on each poll and on each notice from the
| supervisor. These tests count what one of those re-renders does: the
| processes it runs, the files it opens, the registry queries, the host
| checks (DNS, sockets, system files; simulated in the tests) and the HTTP
| requests. The numbers are the table in docs/arquitectura/interfaz.md:
| a change that moves one updates both.
|
*/

/** Docker as the tests see it: the router, one project and one add-on run. */
const RENDER_COST_CONTAINERS = [
    'dockyard' => ['caddy' => 'running'],
    'shop' => ['web' => 'running'],
    'dockyard-addon-mysql' => ['mysql' => 'running'],
];

/** The Host methods that would reach the network or system files. */
const RENDER_COST_HOST_CHECKS = [
    'resolves' => true,
    'acceptsConnections' => false,
    'portInUse' => false,
    'listensOnIpv6Loopback' => false,
    'listenerOf' => null,
    'isOnNetworkVolume' => false,
    'isCliInstalled' => false,
];

/**
 * Process results, for fakeDocker(), of the other programs the screens ask:
 * macOS's `security` and mkcert about the CA, and `sysctl` about the Mac.
 *
 * @return array<string, mixed>
 */
function renderCostProcesses(): array
{
    return [...test()->certificateTools(), "'sysctl' *" => Process::result()];
}

beforeEach(function () {
    $this->readDockerStatusAsTheWindows();
    $this->fakeDocker(RENDER_COST_CONTAINERS, renderCostProcesses());
    Http::fake();

    app(DockyardSettings::class)->update(['editor' => 'cursor']);
    $this->installCa();
    $this->linked('shop', https: true);
    $this->installCertificate('shop');
    $this->linked('blog', https: false);
    app(Dockyard::class)->createAddon(AddonType::MySql);
    app(Dockyard::class)->createAddon(AddonType::Redis);

    $started = OperationKey::project('shop');
    $this->startOperation($started, OperationLabel::Starting);
    file_put_contents(app(Paths::class)->log($started->fileName()), str_repeat("Container shop-web-1 Started\n", 50));
    app(Operations::class)->finish($started, successful: true);
    $this->endOperationProcess($started);

    // The polls come well after the stacks were detected, as in the app. In
    // the same second, ProjectDetector::changedSince() counts the files as
    // changed and each poll would detect them again.
    $this->travel(1)->minute();

    $this->hostChecks = [];

    foreach (RENDER_COST_HOST_CHECKS as $method => $answer) {
        $this->host->shouldReceive($method)->andReturnUsing(function () use ($method, $answer) {
            $this->hostChecks[] = $method;

            return $answer;
        });
    }
});

/**
 * Re-render $component as a poll does and count what it did. Files are
 * given relative to the Dockyard home.
 *
 * @return array{processes: list<string>, files: list<string>, queries: int, host: list<string>, requests: int}
 */
function pollCost(Testable $component): array
{
    forgetAppInstances();

    test()->fakeDocker(RENDER_COST_CONTAINERS, renderCostProcesses());
    Http::fake();
    test()->hostChecks = [];
    DB::connection('dockyard')->flushQueryLog();
    DB::connection('dockyard')->enableQueryLog();

    $files = FileOpenCounter::during(fn () => $component->call('refreshState'));

    $home = app(Paths::class)->home();

    return [
        'processes' => ranProcesses(),
        'files' => array_map(fn (string $path) => str_replace([realpath($home).'/', $home.'/'], '', $path), $files),
        'queries' => count(DB::connection('dockyard')->getQueryLog()),
        'host' => test()->hostChecks,
        'requests' => count(Http::recorded()),
    ];
}

/**
 * Each poll is a request of its own: nothing the app remembered while
 * mounting is there yet. Every instance of an `App\` class the container
 * holds is forgotten; the test doubles (mocks, anonymous stand-ins) are
 * not `App\` classes, so they stay.
 */
function forgetAppInstances(): void
{
    /** @var array<string, mixed> $instances */
    $instances = (new ReflectionProperty(Container::class, 'instances'))->getValue(app());

    foreach ($instances as $abstract => $instance) {
        if (is_object($instance) && str_starts_with($instance::class, 'App\\') && ! (new ReflectionClass($instance))->isAnonymous()) {
            app()->forgetInstance($abstract);
        }
    }

    app()->forgetScopedInstances();
}

/**
 * The processes run since the last fake, as program and subcommand
 * (`docker ps`). The fake has no way to list them, so this goes through an
 * assertion that every one of them passes.
 *
 * @return list<string>
 */
function ranProcesses(): array
{
    $processes = [];

    Process::assertDidntRun(function (PendingProcess $process) use (&$processes): bool {
        $command = (array) $process->command;
        $processes[] = trim(basename((string) $command[0]).' '.($command[1] ?? ''));

        return false;
    });

    return $processes;
}

it('costs what the table in interfaz.md says to poll', function (Testable $component, array $expected) {
    $this->publishDockerStatus(RENDER_COST_CONTAINERS);
    $this->recordSiteChecks(['shop' => ['reachable' => true, 'status' => 200, 'error' => null]]);

    $cost = pollCost($component);

    expect($cost['processes'])->toBe($expected['processes'])
        ->and($cost['files'])->toHaveCount($expected['files'], 'Opened: '.implode(', ', $cost['files']))
        ->and($cost['queries'])->toBe($expected['queries'])
        ->and($cost['host'])->toBe($expected['host'])
        ->and($cost['requests'])->toBe($expected['requests']);
})->with([
    'Proyectos' => [
        fn () => Livewire::test(ProjectsIndex::class),
        ['processes' => [], 'files' => 4, 'queries' => 3, 'host' => [], 'requests' => 0],
    ],
    'detalle de un proyecto: la cabecera' => [
        fn () => Livewire::test(Show::class, ['slug' => 'shop']),
        ['processes' => [], 'files' => 7, 'queries' => 4, 'host' => [], 'requests' => 0],
    ],
    'detalle: pestaña General' => [
        fn () => Livewire::test(Overview::class, ['slug' => 'shop']),
        ['processes' => [], 'files' => 5, 'queries' => 4, 'host' => [], 'requests' => 0],
    ],
    'detalle: pestaña Servicios' => [
        fn () => Livewire::test(Services::class, ['slug' => 'shop']),
        ['processes' => [], 'files' => 4, 'queries' => 7, 'host' => [], 'requests' => 0],
    ],
    'detalle: pestaña Compose' => [
        fn () => Livewire::test(Compose::class, ['slug' => 'shop']),
        ['processes' => [], 'files' => 3, 'queries' => 3, 'host' => [], 'requests' => 0],
    ],
    'detalle: pestaña Actividad' => [
        fn () => Livewire::test(Activity::class, ['slug' => 'shop']),
        ['processes' => [], 'files' => 2, 'queries' => 1, 'host' => [], 'requests' => 0],
    ],
    'detalle: pestaña Caddy' => [
        fn () => Livewire::test(Caddy::class, ['slug' => 'shop']),
        ['processes' => [], 'files' => 3, 'queries' => 1, 'host' => [], 'requests' => 0],
    ],
    'Complementos' => [
        fn () => Livewire::test(AddonsIndex::class),
        ['processes' => [], 'files' => 3, 'queries' => 1, 'host' => [], 'requests' => 0],
    ],
    'panel de un complemento' => [
        fn () => Livewire::test(Manage::class, ['addon' => 'redis']),
        ['processes' => [], 'files' => 2, 'queries' => 1, 'host' => [], 'requests' => 0],
    ],
    'panel: Conexión' => [
        fn () => Livewire::test(Connection::class, ['addon' => 'redis']),
        ['processes' => [], 'files' => 0, 'queries' => 1, 'host' => [], 'requests' => 0],
    ],
    'panel: Bases de datos' => [
        fn () => Livewire::test(Databases::class, ['addon' => 'mysql-1']),
        ['processes' => [], 'files' => 2, 'queries' => 2, 'host' => [], 'requests' => 0],
    ],
    'panel: Ajustes' => [
        fn () => Livewire::test(AddonSettings::class, ['addon' => 'redis']),
        ['processes' => [], 'files' => 2, 'queries' => 1, 'host' => [], 'requests' => 0],
    ],
    'Ajustes: Entorno' => [
        fn () => Livewire::test(Environment::class),
        ['processes' => [], 'files' => 2, 'queries' => 0, 'host' => [], 'requests' => 0],
    ],
    'Ajustes: Entorno de contenedores' => [
        function () {
            test()->useDockyardMachine();

            return Livewire::test(ContainerRuntime::class);
        },
        ['processes' => [], 'files' => 1, 'queries' => 0, 'host' => [], 'requests' => 0],
    ],
    'Ajustes: Mantenimiento' => [
        fn () => Livewire::test(Maintenance::class),
        ['processes' => [], 'files' => 2, 'queries' => 0, 'host' => [], 'requests' => 0],
    ],
    'Ajustes: Volúmenes sin dueño' => [
        fn () => Livewire::withoutLazyLoading()->test(LeftoverVolumes::class),
        ['processes' => [], 'files' => 2, 'queries' => 0, 'host' => [], 'requests' => 0],
    ],
    'panel de la barra de menús' => [
        fn () => Livewire::test(Panel::class),
        ['processes' => [], 'files' => 4, 'queries' => 5, 'host' => [], 'requests' => 0],
    ],
    'estado del router' => [
        fn () => Livewire::test(RouterStatus::class),
        ['processes' => [], 'files' => 2, 'queries' => 0, 'host' => [], 'requests' => 0],
    ],
    'capa de arranque, tras un arranque que salió bien' => [
        function () {
            test()->finishedOperation(OperationKey::launch(), successful: true, label: OperationLabel::StartingDockyard);

            return Livewire::test(LaunchLayer::class);
        },
        ['processes' => [], 'files' => 1, 'queries' => 0, 'host' => [], 'requests' => 0],
    ],
]);

it('asks Docker once per poll while the app is closed', function () {
    $cost = pollCost(Livewire::test(ProjectsIndex::class));

    expect($cost['processes'])->toBe(['docker ps']);
});
