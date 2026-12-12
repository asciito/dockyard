<?php

namespace App\Livewire;

use App\Dockyard\Dockyard;
use App\View\CaddyLog;
use App\View\Failure;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Isolate;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * The container logs of a project, an add-on or the router, followed live while their
 * tab is open: the view polls, and each poll reads the latest lines again
 * with `docker compose logs --tail`. Every read is a short process that ends
 * on its own, so leaving the tab or closing the window leaves no `docker`
 * process behind (unlike `logs -f`, which would hold a request open).
 *
 * `docker compose logs` can be slow, so the logs load on their own: when the
 * tab that holds them is shown (lazy), and in requests of their own
 * (isolated), so the page and its polls never wait for them.
 */
#[Lazy]
#[Isolate]
class ContainerLogs extends Component
{
    /** The most lines the log keeps: the oldest go as new ones arrive. */
    public const LINES = 300;

    /** The project's slug, when the logs are a project's. */
    #[Locked]
    public ?string $project = null;

    /** The add-on's key, when the logs are an add-on's. */
    #[Locked]
    public ?string $addon = null;

    /** Whether the logs are the router's (Caddy's). */
    #[Locked]
    public bool $router = false;

    /** The accessible name of the log. */
    #[Locked]
    public string $label = '';

    /** The most the log grows before it scrolls: sm, md or lg (as `<dock:code>`). */
    #[Locked]
    public string $maxHeight = 'lg';

    /**
     * Whether the user paused the log («Pausar», or scrolling up). The live
     * log sets it from the browser; while it is set, the polls read nothing,
     * so the text stays still to read.
     */
    public bool $paused = false;

    /**
     * Called by the view's poll: render again, and so read the logs again,
     * unless the log is paused.
     */
    public function follow(): void
    {
        if ($this->paused) {
            $this->skipRender();
        }
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.placeholders.container-logs', ['maxHeight' => $params['maxHeight'] ?? 'lg']);
    }

    /**
     * Logs that cannot be read show it in their place, with «Retry» and no
     * poll, and the rest of the page keeps working. The error goes to the
     * app's log; while developing it is thrown as it is.
     */
    public function render(Dockyard $dockyard, CaddyLog $caddyLog): View
    {
        try {
            $logs = $this->read($dockyard, $caddyLog);
        } catch (Throwable $e) {
            if (Failure::surfaces($e)) {
                throw $e;
            }

            Failure::record($e);

            return view('livewire.container-logs', ['logs' => null]);
        }

        return view('livewire.container-logs', ['logs' => $logs]);
    }

    /**
     * The latest lines of the logs. Caddy's come as JSON, one event per
     * line: they are shown as text (CaddyLog).
     */
    private function read(Dockyard $dockyard, CaddyLog $caddyLog): string
    {
        if ($this->router) {
            return $caddyLog->format($dockyard->routerLogs(self::LINES));
        }

        if ($this->project !== null) {
            $project = $dockyard->project($this->project);

            return $project === null ? '' : $dockyard->logs($project, self::LINES);
        }

        $addon = $this->addon === null ? null : $dockyard->addon($this->addon);

        return $addon === null ? '' : $dockyard->addonLogs($addon, self::LINES);
    }
}
