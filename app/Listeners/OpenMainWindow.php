<?php

namespace App\Listeners;

use App\Desktop\MainWindow;
use App\Events\OpenMainWindowClicked;

class OpenMainWindow
{
    public function __construct(private readonly MainWindow $window) {}

    public function handle(OpenMainWindowClicked $event): void
    {
        $this->window->open();
    }
}
