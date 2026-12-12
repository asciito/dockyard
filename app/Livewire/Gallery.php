<?php

namespace App\Livewire;

use App\View\Components\Dock\State;
use App\View\LocalTime;
use App\View\SiteBadge;
use App\View\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use RuntimeException;

/**
 * Every `<dock:…>` component in each of its variants and states, on one
 * page. It only exists in the local and testing environments: the browser
 * tests check it for accessibility in light and dark, and it is where a
 * component is looked at while it is being built.
 */
#[Layout('layouts.gallery')]
class Gallery extends Component
{
    public string $name = 'shop';

    public string $port = '80';

    public string $notes = '';

    public string $service = '';

    public bool $teardownOnQuit = true;

    public bool $accepted = false;

    public string $display = 'grid';

    public string $addonType = 'mysql';

    public string $tls = 'https';

    public string $tab = 'overview';

    public bool $showDialog = false;

    public bool $showFlyout = false;

    public bool $showCover = false;

    public string $flyoutTab = 'type';

    public bool $confirmingRemove = false;

    public int $removed = 0;

    /** Whether the «Errors» section polls an action that fails. */
    public bool $failingPoll = false;

    /**
     * An action that fails unexpectedly: it ends in a toast (ActionFailures).
     */
    public function fail(): void
    {
        throw new RuntimeException('The gallery failed on purpose.');
    }

    /**
     * Polled while $failingPoll is on: the request fails and the window
     * shows one toast, however many polls fail (resources/js/dock/requests.js).
     */
    public function failInPoll(): void
    {
        throw new RuntimeException('The gallery poll failed on purpose.');
    }

    /**
     * The port field shows its error state from the start.
     */
    public function mount(): void
    {
        $this->addError('port', __('The port must be between 1 and 65535.'));
    }

    public function toast(string $variant): void
    {
        $texts = [
            'success' => __('Started :name.', ['name' => 'shop']),
            'info' => __('The router was already running.'),
            'warning' => __(':name started, but it does not respond yet.', ['name' => 'shop']),
            'danger' => __('Could not start :name.', ['name' => 'shop']),
        ];

        $toast = new Toast($texts[$variant] ?? $texts['info'], $variant);

        $this->dispatch(Toast::EVENT, ...$toast->payload());
    }

    /**
     * The action behind the confirmation modal.
     */
    public function remove(): void
    {
        $this->confirmingRemove = false;
        $this->removed++;
    }

    /**
     * The menu bar panel reports its height to resize its window; the
     * gallery has no window to resize.
     */
    public function fit(int $height): void
    {
        $this->skipRender();
    }

    #[Computed]
    public function composeExample(): string
    {
        return <<<'YAML'
            services:
              web:
                image: nginx
                labels:
                  dockyard.service: "true"
                  dockyard.port: "80"
              db:
                image: postgres:17
            YAML;
    }

    #[Computed]
    public function logExample(): string
    {
        return <<<'LOG'
            [10:42:01] Starting shop
             Container shop-db-1  Started
             Container shop-web-1  Stopped
            shop-web-1  | 2026-12-04T10:42:02Z INFO Listening on :80
            shop-web-1  | 2026-12-04T10:42:03Z DEBUG Loaded 12 routes
            shop-web-1  | 2026-12-04T10:42:03Z WARN Cache is cold
            shop-web-1  | 2026-12-04T10:42:04Z ERROR Connection refused
            LOG;
    }

    public function render(LocalTime $localTime): View
    {
        $states = ['running', 'partial', 'stopped', 'unknown', 'failed', 'busy'];

        return view('livewire.gallery', [
            'stateWords' => array_combine($states, array_map(fn (string $state) => State::fromName($state)->word(), $states)),
            'siteBadge' => SiteBadge::of(['reachable' => true, 'status' => 200, 'error' => null, 'failed' => false, 'since' => 1796380920], 30, $localTime),
        ])->title(__('Gallery'));
    }
}
