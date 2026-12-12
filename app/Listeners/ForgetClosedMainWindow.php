<?php

namespace App\Listeners;

use App\Desktop\MainWindow;
use Native\Desktop\Events\Windows\WindowClosed;

/**
 * Once the main window closes, "Open Dockyard" in the menu bar opens it
 * again instead of focusing it. The menu bar popover hides, it never closes.
 */
class ForgetClosedMainWindow
{
    public function __construct(private readonly MainWindow $window) {}

    public function handle(WindowClosed $event): void
    {
        $id = $event->id ?? MainWindow::ID;

        if ($id === MainWindow::ID) {
            $this->window->closed();
        }
    }
}
