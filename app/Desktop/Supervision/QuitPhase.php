<?php

namespace App\Desktop\Supervision;

/**
 * Where a quit requested from the menu bar stands.
 */
enum QuitPhase
{
    /** The teardown runs. */
    case Stopping;

    /** Everything stopped and the app was asked to quit. */
    case Quitting;
}
