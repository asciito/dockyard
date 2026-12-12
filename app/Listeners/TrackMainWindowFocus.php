<?php

namespace App\Listeners;

use App\Desktop\MainWindow;
use Native\Desktop\Events\Windows\WindowBlurred;
use Native\Desktop\Events\Windows\WindowFocused;

/**
 * Whether the main window is in front: the result of an operation is
 * announced with a notification only while it is not.
 */
class TrackMainWindowFocus
{
    public function __construct(private readonly MainWindow $window) {}

    public function handle(WindowFocused|WindowBlurred $event): void
    {
        if (($event->id ?? MainWindow::ID) === MainWindow::ID) {
            $this->window->focused($event instanceof WindowFocused);
        }
    }
}
