<?php

use App\Desktop\MainWindow;
use App\Desktop\Quit;
use App\Events\OpenMainWindowClicked;
use App\Events\OperationNotificationClicked;
use App\Events\QuitClicked;
use Native\Desktop\Events\Windows\WindowBlurred;
use Native\Desktop\Events\Windows\WindowClosed;
use Native\Desktop\Events\Windows\WindowFocused;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\Window;

test('open dockyard in the menu bar opens the main window', function () {
    $this->expectMainWindowOpened();

    event(nativeEvent(OpenMainWindowClicked::class, ['item' => ['label' => 'Abrir Dockyard'], 'combo' => []]));
});

test('quit in the menu bar asks to quit', function () {
    $quit = Mockery::mock(Quit::class);
    $quit->shouldReceive('request')->once();
    $this->instance(Quit::class, $quit);

    event(nativeEvent(QuitClicked::class, ['item' => ['label' => 'Salir de Dockyard'], 'combo' => []]));
});

test('closing the main window forgets that it is open', function () {
    markMainWindowOpen();

    event(nativeEvent(WindowClosed::class, ['id' => MainWindow::ID]));

    App::shouldReceive('focus')->never();
    $this->expectMainWindowOpened();
    app(MainWindow::class)->open();
});

test('closing another window keeps the main window open', function () {
    markMainWindowOpen();

    event(nativeEvent(WindowClosed::class, ['id' => 'settings']));

    App::shouldReceive('focus')->once();
    Window::shouldReceive('open')->never();
    app(MainWindow::class)->open();
});

test('the main window is in front while it has the focus', function () {
    markMainWindowOpen();

    event(nativeEvent(WindowFocused::class, ['id' => MainWindow::ID]));
    expect(app(MainWindow::class)->isInFront())->toBeTrue();

    event(nativeEvent(WindowBlurred::class, ['id' => MainWindow::ID]));
    expect(app(MainWindow::class)->isInFront())->toBeFalse();

    event(nativeEvent(WindowFocused::class, ['id' => MainWindow::ID]));
    event(nativeEvent(WindowClosed::class, ['id' => MainWindow::ID]));
    expect(app(MainWindow::class)->isInFront())->toBeFalse();
});

test('clicking the notification of an operation opens where its result shows', function (string $reference, Closure $url) {
    $window = $this->expectMainWindowOpened();

    event(nativeEvent(OperationNotificationClicked::class, ['reference' => $reference, 'event' => OperationNotificationClicked::class]));

    $window->shouldHaveReceived('url')->with($url());
})->with([
    'a project' => ['project:shop', fn () => route('projects.show', ['slug' => 'shop', 'tab' => 'activity'])],
    'an add-on' => ['addon:mysql', fn () => route('addons.index', ['addon' => 'mysql'])],
    'the router' => ['router', fn () => route('settings')],
]);

/**
 * The events come from the native app; their constructors are not part of
 * what Dockyard relies on, only the properties its listeners read.
 *
 * @template T of object
 *
 * @param  class-string<T>  $class
 * @param  array<string, mixed>  $properties
 * @return T
 */
function nativeEvent(string $class, array $properties = []): object
{
    $event = (new ReflectionClass($class))->newInstanceWithoutConstructor();

    foreach ($properties as $name => $value) {
        $event->{$name} = $value;
    }

    return $event;
}

function markMainWindowOpen(): void
{
    test()->expectMainWindowOpened();
    app(MainWindow::class)->open();
}
