<?php

namespace App\Desktop;

use App\Dockyard\Host\Host;
use Native\Desktop\Facades\Alert;
use Native\Desktop\Facades\App;

/**
 * Dockyard runs only on macOS 15 or later (docs/guias/empaquetado.md).
 * NativePHP has no setting for the minimum macOS of the package, and
 * Electron and the bundled PHP open from macOS 13 and 12, so the app checks
 * it as it launches: on an older macOS it says why and quits before doing
 * anything else.
 */
class MinimumMacOS
{
    public const VERSION = 15;

    public function __construct(private readonly Host $host) {}

    /**
     * Whether this Mac runs a macOS Dockyard supports. When macOS does not
     * say its version, the launch goes on: the check must not lock anyone out.
     */
    public function isMet(): bool
    {
        $version = $this->host->macOSVersion();

        return $version === null || $version >= self::VERSION;
    }

    /**
     * Say which macOS Dockyard needs and quit.
     */
    public function refuse(): void
    {
        Alert::new()->error(
            __('Dockyard needs macOS :version or later', ['version' => self::VERSION]),
            __('Update macOS in System Settings → General → Software Update, then open Dockyard again.'),
        );

        App::quit();
    }
}
