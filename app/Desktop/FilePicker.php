<?php

namespace App\Desktop;

use Native\Desktop\Dialog;

/**
 * The system's file picker, behind a class of its own so the tests can
 * answer for the user: NativePHP's Dialog is built with a static call.
 */
class FilePicker
{
    /**
     * The path of the file the user picks, or null when they close the picker.
     */
    public function file(string $title, string $button): ?string
    {
        $path = Dialog::new()->title($title)->button($button)->open();

        return is_string($path) && $path !== '' ? $path : null;
    }

    /**
     * The path of the folder the user picks, or null when they close the picker.
     */
    public function folder(string $title, string $button): ?string
    {
        $path = Dialog::new()->title($title)->folders()->button($button)->open();

        return is_string($path) && $path !== '' ? $path : null;
    }
}
