<?php

namespace App\Providers;

use App\Desktop\BrowserPanel;
use App\Desktop\Localization;
use App\Desktop\MainWindow;
use App\Desktop\MinimumMacOS;
use App\Desktop\Quit;
use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Stubs;
use App\Events\OpenMainWindowClicked;
use App\Events\QuitClicked;
use App\Livewire\MenuBar\Panel as MenuBarPanel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\ChildProcess;
use Native\Desktop\Facades\Menu;
use Native\Desktop\Facades\MenuBar;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    /**
     * Runs once the native app has booted.
     */
    public function boot(): void
    {
        // A quit requested before a crash must not make the new supervisor
        // quit, nor the windows show it: forgotten before anything can fail.
        app(Quit::class)->clear();

        // A session that ended abruptly leaves its window marks behind: this
        // one starts with no window, whatever the last one left.
        app(MainWindow::class)->closed();

        // The system's language, for every request from now on (see Localization),
        // and for the menu bar's context menu below, which keeps it until the app reopens.
        $localization = app(Localization::class);
        $localization->rememberSystemLocale();
        $localization->apply();

        // Dockyard runs only on macOS 15 or later. After the
        // language, so the dialog speaks the user's; before anything else.
        $minimumMacOS = app(MinimumMacOS::class);

        if (! $minimumMacOS->isMet()) {
            $minimumMacOS->refuse();

            return;
        }

        // Before the window asks for any page. A failure is reported and the
        // launch goes on, so the menu bar can still quit and tear down. An
        // unreadable database is not migrated: the window opens on the
        // recovery screen instead (EnsureRegistryIsReadable).
        $database = app(DockyardDatabase::class);
        $readable = $database->problem() === null;

        if ($readable) {
            rescue(fn () => $database->ensureMigrated());
        }

        // The stubs of this version, for the ones the user did not edit. Without
        // them Dockyard uses the ones it ships.
        rescue(fn () => app(Stubs::class)->publish());

        // native:run copies the project's storage/ over the app's on every
        // launch, compiled views included, and the copies get a fresh date:
        // Blade would take a view compiled from an older source as current.
        Artisan::call('view:clear');

        Menu::default();

        // Opened by logging in, Dockyard stays in the menu bar without a window.
        if (! app(Dockyard::class)->launchedAtLogin()) {
            app(MainWindow::class)->open(force: true);
        }

        // While developing, the panel can also open in a browser (see BrowserPanel).
        if ($link = app(BrowserPanel::class)->entryUrl(route('projects.index'))) {
            Log::info("Open the panel in a browser: {$link}");
        }

        // Like Herd, Dockyard lives in the menu bar: closing the window keeps
        // it running there. Quitting from the menu bar stops everything first
        // (see App\Desktop\Quit); ⌘Q quits at once and tears down in the background.
        MenuBar::create()
            ->route('menubar')
            ->icon(resource_path('images/menuBarIconTemplate.png'))
            ->tooltip('Dockyard')
            ->width(MenuBarPanel::WIDTH)
            ->height(460)
            ->resizable(false)
            ->vibrancy('menu')
            ->showDockIcon()
            ->withContextMenu(Menu::make(
                Menu::label(__('Open Dockyard'))->event(OpenMainWindowClicked::class),
                Menu::separator(),
                Menu::label(__('Quit Dockyard'))->event(QuitClicked::class),
            ));

        // Operations whose process died with the last session (a crash, a
        // restart of the computer) are recorded as failed.
        rescue(fn () => app(Operations::class)->settleOrphans());

        // The supervisor keeps every window in sync and carries out quits from
        // the menu bar. It also starts the watchdog that tears everything down
        // when the app goes away without warning (Cmd+Q, a crash).
        ChildProcess::artisan(
            'dockyard:supervise',
            alias: 'dockyard-supervisor',
            persistent: true,
            handlesOwnShutdown: true,
        );

        // The launch wakes Docker and starts the router and what is marked.
        // It reads the registry: it waits for one that can be read.
        // Before the setup assistant is completed there is nothing to start:
        // the assistant launches it when it ends.
        // The result of an older launch is forgotten, or the launch layer would show its failure.
        // Not while another process holds the launch: it is not over.
        if ($readable && app(Dockyard::class)->onboardingCompleted() && app(Dockyard::class)->needsLaunch()) {
            app(Operations::class)->dispatch(OperationKey::launch(), OperationLabel::StartingDockyard, ['dockyard:launch'], notify: true, step: app(Dockyard::class)->launchFirstStep());
        } elseif (($lock = app(Operations::class)->hold(OperationKey::launch())) !== null) {
            app(Operations::class)->forget(OperationKey::launch());
            $lock->release();
        }
    }

    /**
     * As NativePHP's own configuration: no time limit on a request. A native
     * dialog keeps the request waiting until the user answers it, and past
     * the limit PHP stops the whole server, not only that request.
     */
    public function phpIni(): array
    {
        return [
            'memory_limit' => '512M',
            'max_execution_time' => '0',
            'max_input_time' => '0',
        ];
    }
}
