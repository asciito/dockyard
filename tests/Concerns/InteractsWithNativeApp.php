<?php

namespace Tests\Concerns;

use App\Desktop\MainWindow;
use Mockery;
use Mockery\MockInterface;
use Native\Desktop\Facades\Window;
use Native\Desktop\Windows\Window as NativeWindow;

/**
 * The NativePHP app around Dockyard: running inside it and its main window.
 */
trait InteractsWithNativeApp
{
    /**
     * Run as inside the NativePHP app, which takes the branches of the app
     * that only exist there (native dialogs, the file picker).
     */
    protected function insideNativeApp(): void
    {
        config(['nativephp-internal.running' => true]);
    }

    /**
     * Expect the main window to open once, and return the window to inspect
     * how it was set up.
     */
    protected function expectMainWindowOpened(): MockInterface
    {
        $window = Mockery::mock(NativeWindow::class);
        $window->shouldIgnoreMissing($window);

        Window::shouldReceive('open')->once()->with(MainWindow::ID)->andReturn($window);

        return $window;
    }
}
