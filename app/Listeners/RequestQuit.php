<?php

namespace App\Listeners;

use App\Desktop\Quit;
use App\Events\QuitClicked;

class RequestQuit
{
    public function __construct(private readonly Quit $quit) {}

    public function handle(QuitClicked $event): void
    {
        $this->quit->request();
    }
}
