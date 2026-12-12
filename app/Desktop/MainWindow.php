<?php

namespace App\Desktop;

use Illuminate\Support\Facades\Cache;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\Window;

/**
 * The main window, opened at launch and again from the menu bar after it was
 * closed (closing it leaves Dockyard running in the menu bar). Whether it is
 * open is tracked with the WindowClosed event, and whether it is in front
 * with WindowFocused and WindowBlurred. Both live in the cache, which the
 * supervisor's process shares, so any instance sees the same window.
 */
class MainWindow
{
    public const ID = 'main';

    private const OPEN_KEY = 'dockyard.main-window.open';

    private const FOCUSED_KEY = 'dockyard.main-window.focused';

    /**
     * Open the window, or focus it (at $url when one is given) if it is open.
     */
    public function open(?string $url = null, bool $force = false): void
    {
        if (! $force && Cache::get(self::OPEN_KEY, false)) {
            if ($url !== null) {
                Window::get(self::ID)->url($url);
            }

            App::focus();

            return;
        }

        Window::open(self::ID)
            ->url($url ?? route('projects.index'))
            ->title('Dockyard')
            ->width(1240)
            ->height(800)
            ->minWidth(960)
            ->minHeight(640)
            ->titleBarHiddenInset()
            ->rememberState();

        Cache::forever(self::OPEN_KEY, true);
    }

    public function closed(): void
    {
        Cache::forget(self::OPEN_KEY);
        Cache::forget(self::FOCUSED_KEY);
    }

    public function focused(bool $focused): void
    {
        Cache::forever(self::FOCUSED_KEY, $focused);
    }

    /**
     * Whether the window is open and in front, where the user sees what
     * happens in it.
     */
    public function isInFront(): bool
    {
        return Cache::get(self::OPEN_KEY, false) && Cache::get(self::FOCUSED_KEY, false);
    }
}
