<?php

namespace App\Dockyard\Host;

/**
 * An application of the Mac that a setting chooses (the editor, the
 * terminal, the database client), so Dockyard can tell whether it is
 * installed.
 */
interface DesktopApplication
{
    /**
     * The name of its bundle in the Applications folder, without `.app`
     * (also what `open -a` takes).
     */
    public function application(): string;

    /**
     * The name shown in the interface.
     */
    public function label(): string;
}
