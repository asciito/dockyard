<?php

use App\Desktop\MainWindow;
use App\Desktop\MinimumMacOS;
use App\Desktop\Quit;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Runtime\Resources;
use App\Dockyard\Settings;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;
use App\Events\OpenMainWindowClicked;
use App\Events\QuitClicked;
use App\Models\Addon;
use App\Models\Project;
use App\Providers\NativeAppServiceProvider;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Process;
use Mockery\MockInterface;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\ChildProcess;
use Native\Desktop\Facades\Menu;
use Native\Desktop\Facades\MenuBar;
use Native\Desktop\Facades\Window;
use Native\Desktop\Menu\Items\Label;
use Native\Desktop\Windows\Window as NativeWindow;

beforeEach(function () {
    // Booting clears the compiled views: never the ones the other parallel tests use.
    config(['view.compiled' => dirname($this->home).'/views']);
    File::ensureDirectoryExists(config('view.compiled'));

    $this->fakeDocker(results: $this->operationLaunches("4242\n"));
    app(Settings::class)->update(['start_router_on_launch' => false]);

    $this->window = chainable(NativeWindow::class);
    Window::shouldReceive('open')->with(MainWindow::ID)->andReturn($this->window)->byDefault();

    $this->menuBar = Mockery::mock();
    $this->menuBar->shouldReceive(
        'route', 'icon', 'tooltip', 'width', 'height', 'resizable', 'vibrancy', 'showDockIcon', 'withContextMenu',
    )->andReturnSelf()->byDefault();
    MenuBar::shouldReceive('create')->andReturn($this->menuBar)->byDefault();

    Menu::shouldReceive('default', 'separator', 'make')->byDefault();
    Menu::shouldReceive('label')->andReturnUsing(fn () => chainable(Label::class))->byDefault();

    $this->childProcess = ChildProcess::spy();
    App::shouldReceive('getSystemLocale')->andReturn('es-MX')->byDefault();
});

test('launching publishes the stubs', function () {
    (new NativeAppServiceProvider)->boot();

    expect(app(Paths::class)->stub('router/compose.stub'))->toBeFile();
});

test('launching goes on when the stubs cannot be published', function () {
    Exceptions::fake();
    File::ensureDirectoryExists($this->home);
    file_put_contents($this->home.'/stubs', 'in the way');

    (new NativeAppServiceProvider)->boot();

    $this->childProcess->shouldHaveReceived('artisan');
    Exceptions::assertReported(ErrorException::class);
});

test('launching shows the interface in the language of the system', function () {
    App::shouldReceive('getSystemLocale')->andReturn('en-US');

    (new NativeAppServiceProvider)->boot();

    expect(app()->getLocale())->toBe('en');
});

test('launching on a macos older than 15 says why and quits before anything else', function () {
    $this->host->shouldReceive('macOSVersion')->andReturn(14);
    // NativePHP's Alert is built with a static call: the dialog cannot be mocked.
    $minimumMacOS = Mockery::mock(MinimumMacOS::class, [$this->host])->makePartial();
    $minimumMacOS->shouldReceive('refuse')->once();
    $this->instance(MinimumMacOS::class, $minimumMacOS);
    Window::shouldReceive('open')->never();
    MenuBar::shouldReceive('create')->never();

    (new NativeAppServiceProvider)->boot();

    $this->childProcess->shouldNotHaveReceived('artisan');
});

test('launching goes on with macos 15 or a version macos does not report', function (?int $version) {
    $this->host->shouldReceive('macOSVersion')->andReturn($version);
    App::shouldReceive('quit')->never();

    (new NativeAppServiceProvider)->boot();

    $this->childProcess->shouldHaveReceived('artisan')->withArgs(fn (...$args) => $args[0] === 'dockyard:supervise');
})->with(['macos 15' => 15, 'no version' => null]);

test('launching drops compiled views copied from an older source', function () {
    file_put_contents(config('view.compiled').'/stale.php', '<?php echo $legacyResolvers;');

    (new NativeAppServiceProvider)->boot();

    expect(config('view.compiled').'/stale.php')->not->toBeFile();
});

test('launching goes on when the registry database cannot be brought up to date', function () {
    Exceptions::fake();
    $this->registryDatabaseFromNewerVersion();

    (new NativeAppServiceProvider)->boot();

    Exceptions::assertReported(fn (DockyardException $e) => str_contains($e->getMessage(), 'older than its database'));
    $this->childProcess->shouldHaveReceived('artisan')->withArgs(fn (...$args) => $args[0] === 'dockyard:supervise');
});

test('launching from the login item stays in the menu bar without a window', function () {
    $this->simulateLaunchAtLogin();
    Window::shouldReceive('open')->never();

    (new NativeAppServiceProvider)->boot();

    $this->menuBar->shouldHaveReceived('route')->with('menubar');
});

test('launching opens the main window even if it was left marked as open', function () {
    Cache::forever('dockyard.main-window.open', true);
    Window::shouldReceive('open')->once()->with(MainWindow::ID)->andReturn($this->window);

    (new NativeAppServiceProvider)->boot();
});

test('opening the main window after a launch at login does not take a leftover mark for an open window', function () {
    Cache::forever('dockyard.main-window.open', true);
    Cache::forever('dockyard.main-window.focused', true);
    $this->simulateLaunchAtLogin();
    Window::shouldReceive('open')->never();

    (new NativeAppServiceProvider)->boot();

    expect(app(MainWindow::class)->isInFront())->toBeFalse();
    Window::shouldReceive('open')->once()->with(MainWindow::ID)->andReturn($this->window);
    App::shouldReceive('focus')->never();

    app(MainWindow::class)->open();
});

test('launching logs the browser link only when the browser panel is on', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $this->insideNativeApp();
    config(['dockyard.browser_panel' => false, 'nativephp-internal.secret' => 'launch-secret']);
    $log = Log::spy();

    (new NativeAppServiceProvider)->boot();
    $log->shouldNotHaveReceived('info');

    config(['dockyard.browser_panel' => true]);
    (new NativeAppServiceProvider)->boot();
    $log->shouldHaveReceived('info')->once()->withArgs(fn (string $message) => str_contains($message, '?browser_panel='));
});

test('the menu bar context menu opens the main window and quits', function () {
    $open = chainable(Label::class);
    $quit = chainable(Label::class);
    Menu::shouldReceive('label')->with('Abrir Dockyard')->andReturn($open);
    Menu::shouldReceive('label')->with('Salir de Dockyard')->andReturn($quit);

    (new NativeAppServiceProvider)->boot();

    $open->shouldHaveReceived('event')->with(OpenMainWindowClicked::class);
    $quit->shouldHaveReceived('event')->with(QuitClicked::class);
    $this->menuBar->shouldHaveReceived('showDockIcon');
});

test('launching starts the supervisor', function () {
    (new NativeAppServiceProvider)->boot();

    $names = array_map(fn (ReflectionParameter $parameter) => $parameter->getName(), (new ReflectionMethod($this->childProcess, 'artisan'))->getParameters());

    $this->childProcess->shouldHaveReceived('artisan')->once()->withArgs(function (...$args) use ($names) {
        $named = array_combine(array_slice($names, 0, count($args)), $args);

        return $named['cmd'] === 'dockyard:supervise'
            && $named['alias'] === 'dockyard-supervisor'
            && $named['persistent'] === true
            && $named['handlesOwnShutdown'] === true;
    });
});

test('launching forgets a quit requested before a crash', function () {
    requestQuitBeforeCrash();

    (new NativeAppServiceProvider)->boot();

    expect(app(Quit::class)->pending())->toBeFalse();
});

test('launching forgets a quit requested before a crash before anything else can fail', function () {
    requestQuitBeforeCrash();
    MenuBar::shouldReceive('create')->andThrow(new RuntimeException('The menu bar could not be created.'));

    expect(fn () => (new NativeAppServiceProvider)->boot())->toThrow(RuntimeException::class)
        ->and(app(Quit::class)->pending())->toBeFalse();
});

function requestQuitBeforeCrash(): void
{
    JsonFile::write(app(Paths::class)->quitRequest(), ['requested_at' => now()->toIso8601String()]);
}

test('launching records the operations left behind by the last session as failed', function () {
    $this->startOperation(OperationKey::project('shop'));
    $this->endOperationProcess(OperationKey::project('shop'));

    (new NativeAppServiceProvider)->boot();

    expect(json_decode(file_get_contents(app(Paths::class)->operation('project.shop')), true))->toMatchArray(['running' => false, 'successful' => false]);
});

test('launching runs the launch when the router starts on launch', function () {
    app(Settings::class)->update(['start_router_on_launch' => true]);

    (new NativeAppServiceProvider)->boot();

    // Born with its first step, so a window that paints before its process does already shows the layer.
    $launch = app(Operations::class)->state(OperationKey::launch());
    expect($launch)
        ->label->toBe(OperationLabel::StartingDockyard)
        ->notify->toBeTrue()
        ->and($launch->step?->english())->toBe('Waiting for Docker…');
    Process::assertRan(fn (PendingProcess $p) => in_array('dockyard:launch', $p->command, true));
});

test('launching runs the launch when something is marked to start', function (Closure $mark) {
    $mark();

    (new NativeAppServiceProvider)->boot();

    Process::assertRan(fn (PendingProcess $p) => in_array('dockyard:launch', $p->command, true));
})->with([
    'a project' => [fn () => Project::factory()->create(['slug' => 'shop', 'start_on_launch' => true])],
    'an add-on' => [fn () => Addon::factory()->create(['start_on_launch' => true])],
]);

test('launching in managed mode runs the launch with nothing to start, to start the machine', function () {
    app(Settings::class)->useMachine(new Resources(2, 4, 60), ['/Users/jane']);

    (new NativeAppServiceProvider)->boot();

    Process::assertRan(fn (PendingProcess $p) => in_array('dockyard:launch', $p->command, true));
});

test('launching runs nothing before the setup assistant is completed: the assistant starts it', function () {
    $this->freshInstallation();
    app(Settings::class)->update(['start_router_on_launch' => true]);

    (new NativeAppServiceProvider)->boot();

    Process::assertDidntRun(fn (PendingProcess $p) => in_array('dockyard:launch', $p->command, true));
});

test('launching runs nothing when nothing starts on launch, in external mode, and forgets an older launch', function () {
    Project::factory()->create(['slug' => 'shop']);
    app(Operations::class)->dispatch(OperationKey::launch(), OperationLabel::StartingDockyard, ['dockyard:launch']);
    app(Operations::class)->finish(OperationKey::launch(), false);
    $this->fakeDocker();

    (new NativeAppServiceProvider)->boot();

    Process::assertNothingRan();
    expect(app(Operations::class)->state(OperationKey::launch())->label)->toBeNull();
});

test('launching leaves alone a launch another process is still running', function () {
    Project::factory()->create(['slug' => 'shop']);
    $this->fakeDocker();
    $this->startOperation(OperationKey::launch(), OperationLabel::StartingDockyard);

    (new NativeAppServiceProvider)->boot();

    expect(app(Operations::class)->running(OperationKey::launch()))->toBeTrue();
});

test('launching with a database that cannot be read runs no launch and still supervises', function () {
    Exceptions::fake();
    app(Settings::class)->update(['start_router_on_launch' => true]);
    $this->unreadableRegistryDatabase();

    (new NativeAppServiceProvider)->boot();

    Process::assertNothingRan();
    Exceptions::assertNothingReported();
    $this->childProcess->shouldHaveReceived('artisan')->withArgs(fn (...$args) => $args[0] === 'dockyard:supervise');
});

test('a request has no time limit, so a native dialog can stay open', function () {
    expect((new NativeAppServiceProvider)->phpIni())
        ->toMatchArray(['max_execution_time' => '0', 'max_input_time' => '0']);
});

/**
 * A mock whose every call returns the mock itself, for fluent builders.
 *
 * @param  class-string  $class
 */
function chainable(string $class): MockInterface
{
    $mock = Mockery::mock($class);
    $mock->shouldIgnoreMissing($mock);

    return $mock;
}
