<?php

namespace App\Livewire\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Host\Host;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationState;
use App\Dockyard\Support\LocalDomain;
use App\Dockyard\Support\Message;
use App\Events\StateChanged;
use App\Livewire\OperationOutcomes;
use App\View\Failure;
use App\View\OperationOutcome;
use App\View\PathMask;
use App\View\Toast;
use Closure;
use InvalidArgumentException;
use Livewire\Attributes\On;
use Native\Desktop\Facades\Shell;
use Throwable;

/**
 * What every component of a window shares: re-rendering on the supervisor's
 * notices and polling only as a fallback (pollInterval()), toasts (notify(),
 * toast()), turning failures into a toast (attempt()), launching operations
 * (operate(), and the lifecycle of projects, add-ons, the router and
 * Dockyard itself on top of it) and talking to the system (the browser,
 * Finder, the editor, a terminal) through NativePHP inside the app and Host
 * outside it. See docs/arquitectura/interfaz.md.
 */
trait InteractsWithDesktop
{
    /** How often a window of the app polls: only in case a notice got lost. */
    private const FALLBACK_POLL = '30s';

    /**
     * Re-render as soon as the supervisor reports a change, made from any
     * window, the CLI or Docker itself. Polling stays as the fallback (in a
     * regular browser, or for logs).
     */
    #[On('native:'.StateChanged::class)]
    public function refreshState(): void {}

    /**
     * The wire:poll interval. In the app the supervisor's notices bring every
     * change, so polling only makes up for a lost one; the log of a running
     * operation is the exception, since the supervisor does not watch logs.
     * In a browser no notice arrives, so $interval is the pace.
     */
    protected function pollInterval(string $interval, bool $followsLog = false): string
    {
        return $this->runningInNativeApp() && ! $followsLog ? self::FALLBACK_POLL : $interval;
    }

    /**
     * Show a toast in this window: success, warning, danger or info. A danger
     * toast stays until it is closed; the rest go away after five seconds.
     */
    protected function notify(string $text, string $variant = 'success', ?string $heading = null, ?int $duration = null): void
    {
        $this->toast(new Toast(PathMask::mask($text), $variant, $heading, $duration));
    }

    /**
     * Show a toast already built, such as the outcome of an operation.
     */
    protected function toast(Toast $toast): void
    {
        $this->dispatch(Toast::EVENT, ...$toast->payload());
    }

    /**
     * Run an action and turn its errors into a toast instead of an error
     * page (Failure): Dockyard's own in the language of the interface and
     * without what a command printed, anything unexpected in one sentence
     * that points to the app's log. While developing, an unexpected error is
     * thrown as it is.
     * Warnings the domain left along the way (Caddy rejecting a reload) are
     * shown in place of the success toast: the action was done, but not all
     * of it took effect.
     */
    protected function attempt(callable $callback, ?string $success = null): mixed
    {
        try {
            $result = $callback();
            $warnings = app(Dockyard::class)->pullWarnings();

            foreach ($warnings as $warning) {
                Failure::recordMessage($warning);
                $this->notify($warning->notice(), 'warning');
            }

            if ($warnings === [] && $success !== null) {
                $this->notify($success);
            }

            return $result;
        } catch (Throwable $e) {
            if (Failure::surfaces($e)) {
                throw $e;
            }

            Failure::record($e);
            $this->notify(Failure::of($e)->text, 'danger');
        }

        return null;
    }

    /**
     * What a failed operation says where its result shows: «No se pudo
     * agregar shop: <reason>». Empty unless it failed.
     */
    protected function failureOf(OperationKey $key, OperationState $operation): string
    {
        if (! $operation->failed() || $operation->label === null) {
            return '';
        }

        $reason = PathMask::mask($operation->failureHint() ?? '');

        $outcome = $operation->label->outcome(false, $key);

        return $reason === '' ? $outcome : __(':outcome: :reason', ['outcome' => $outcome, 'reason' => $reason]);
    }

    /**
     * Launch a slow action in the background. Being launched from the app,
     * its result is announced with a toast in this window when it ends
     * (OperationOutcomes), and with a notification if the window is not in
     * front. The toast that says it started names $subject when given
     * («Agregando shop…»).
     *
     * Nothing is launched while the same operation runs, and then nothing
     * is said: the view already shows it. When a command typed in the
     * terminal holds it, the refusal is shown as its failure. Returns
     * whether it launched. With $announce false the toast that says it
     * started is left to the caller, which launches several at once.
     *
     * @param  non-empty-list<string>  $command  artisan command and arguments
     */
    protected function operate(OperationKey $key, OperationLabel $label, array $command, ?string $subject = null, ?Message $step = null, bool $announce = true): bool
    {
        $operations = app(Operations::class);

        if (! $operations->dispatch($key, $label, $command, notify: true, step: $step)) {
            $refusal = OperationOutcome::of($key, $operations->state($key), app(Dockyard::class));

            if ($refusal !== null) {
                $this->toast($refusal->toast());
            }

            return false;
        }

        if ($announce) {
            $started = $subject === null
                ? __(':operation…', ['operation' => $label->translated()])
                : __(':operation :subject…', ['operation' => $label->translated(), 'subject' => $subject]);

            $this->notify($started, 'info');
        }

        $this->dispatch(OperationOutcomes::OPERATION_STARTED, key: $key->value());

        return true;
    }

    /**
     * Start, stop or restart a project in the background, as its buttons do.
     * The caller checks that it is registered.
     */
    protected function controlProject(string $slug, OperationLabel $label, bool $announce = true): bool
    {
        $command = match ($label) {
            OperationLabel::Starting => 'dockyard:up',
            OperationLabel::Stopping => 'dockyard:down',
            OperationLabel::Restarting => 'dockyard:restart',
            default => throw new InvalidArgumentException("[{$label->name}] is not a lifecycle operation of a project."),
        };

        return $this->operate(OperationKey::project($slug), $label, [$command, '--', $slug], announce: $announce);
    }

    /**
     * Start, stop, restart, remove or reset an add-on in the background;
     * applying changes to it restarts it. The caller checks that it exists.
     *
     * @param  list<string>  $options  such as --purge, for removing it
     */
    protected function controlAddon(string $key, OperationLabel $label, array $options = []): bool
    {
        $action = match ($label) {
            OperationLabel::Starting => 'up',
            OperationLabel::Stopping => 'down',
            OperationLabel::Restarting, OperationLabel::ApplyingChanges => 'restart',
            OperationLabel::Removing => 'remove',
            OperationLabel::ResettingData => 'reset',
            default => throw new InvalidArgumentException("[{$label->name}] is not a lifecycle operation of an add-on."),
        };

        return $this->operate(OperationKey::addon($key), $label, ['dockyard:addon', ...$options, '--', $action, $key]);
    }

    /**
     * Start, stop or recreate the router, or reload Caddy's configuration,
     * in the background.
     */
    protected function controlRouter(OperationLabel $label): bool
    {
        $action = match ($label) {
            OperationLabel::StartingRouter, OperationLabel::ApplyingRouterChanges => 'up',
            OperationLabel::StoppingRouter => 'down',
            OperationLabel::ReloadingCaddyConfiguration => 'sync',
            default => throw new InvalidArgumentException("[{$label->name}] is not a lifecycle operation of the router."),
        };

        return $this->operate(OperationKey::router(), $label, ['dockyard:router', $action]);
    }

    /**
     * Start what Dockyard starts when it opens (Launch), from its first
     * step, and say so.
     */
    protected function launchDockyard(): void
    {
        $this->operate(OperationKey::launch(), OperationLabel::StartingDockyard, ['dockyard:launch'], step: app(Dockyard::class)->launchFirstStep());
    }

    /**
     * Hand the launch to the supervisor, from its first step, without
     * saying anything here: for a window that is about to leave.
     */
    protected function handLaunchToSupervisor(): void
    {
        app(Operations::class)->dispatch(OperationKey::launch(), OperationLabel::StartingDockyard, ['dockyard:launch'], notify: true, step: app(Dockyard::class)->launchFirstStep());
    }

    /**
     * Cancel the running operation of $key, once its dialog confirms it,
     * and say so. $subject names what it worked on; it is read only after
     * cancelling.
     *
     * @param  Closure(): string  $subject
     */
    protected function cancelRunning(OperationKey $key, Closure $subject): void
    {
        $operations = app(Operations::class);
        $label = $operations->state($key)->labelText();

        if ($operations->cancel($key)) {
            $this->notify(__('Cancelled :operation on :name', ['operation' => $label, 'name' => $subject()]), 'info');
        } else {
            $this->notify(__('The operation had already finished.'), 'info');
        }
    }

    /**
     * Whether the request is served by the NativePHP shell (Electron sets
     * NATIVEPHP_RUNNING) rather than a regular browser.
     */
    protected function runningInNativeApp(): bool
    {
        return (bool) config('nativephp-internal.running');
    }

    /**
     * Open a registered project's site in the browser. The client sends only
     * the slug; the URL is built here, so a client cannot open any other
     * URL or a local file.
     */
    public function openSite(string $slug): void
    {
        $dockyard = app(Dockyard::class);

        if ($project = $dockyard->project($slug)) {
            $this->openUrl($dockyard->url($project));
        }
    }

    /**
     * Open an add-on's web console (RustFS, Mailpit) in the browser.
     */
    public function openAddonConsole(string $id): void
    {
        $dockyard = app(Dockyard::class);
        $addon = $dockyard->addon($id);

        if ($addon && $url = $dockyard->addonWebUrl($addon)) {
            $this->openUrl($url);
        }
    }

    /**
     * Open a page served by Dockyard. Anything else (another host, file://,
     * a custom scheme) is refused: a forged value must never reach the
     * system's URL handler.
     */
    protected function openUrl(string $url): void
    {
        if (! LocalDomain::isUrl($url)) {
            throw new InvalidArgumentException("Dockyard only opens its own sites, not [{$url}].");
        }

        $this->launch($url);
    }

    /**
     * Open a fixed https page outside Dockyard, such as a download page. Only
     * for addresses written in the code, never for values from the client.
     */
    protected function openWebsite(string $url): void
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new InvalidArgumentException("Dockyard only opens https websites, not [{$url}].");
        }

        $this->launch($url);
    }

    private function launch(string $url): void
    {
        if ($this->runningInNativeApp()) {
            Shell::openExternal($url);

            return;
        }

        app(Host::class)->open($url);
    }

    /**
     * Show a folder's contents in Finder. Shell::showInFolder() reveals the
     * item inside its parent folder, which is right for files but opens the
     * folder above for a project, so folders are opened directly.
     */
    protected function reveal(string $path): void
    {
        if (is_dir($path)) {
            app(Host::class)->open($path);

            return;
        }

        if ($this->runningInNativeApp()) {
            Shell::showInFolder($path);

            return;
        }

        app(Host::class)->open(dirname($path));
    }
}
