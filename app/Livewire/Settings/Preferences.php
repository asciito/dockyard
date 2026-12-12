<?php

namespace App\Livewire\Settings;

use App\Dockyard\Dockyard;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Host\Editor;
use App\Dockyard\Host\Terminal;
use App\Dockyard\Operations\OperationLabel;
use App\Events\StateChanged;
use App\Livewire\Concerns\InteractsWithDesktop;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The preferences form of Settings. It does not poll, so nothing re-renders
 * it while the user types; a change saved elsewhere fills it again while
 * the user is not editing it (refreshState()).
 */
class Preferences extends Component
{
    use InteractsWithDesktop;

    /** Sent when saving started an operation on the router, for Settings\Environment to show it. */
    public const OPERATION_STARTED = 'router-operation-started';

    public int $httpPort = 80;

    public int $httpsPort = 443;

    /** Kept by macOS, not in config.json: read when the form loads. */
    public bool $openAtLogin = false;

    public bool $startRouterOnLaunch = true;

    public bool $teardownOnQuit = true;

    public bool $httpsByDefault = true;

    public bool $exposeToNetwork = false;

    public string $editor = 'code';

    public string $terminal = 'terminal';

    public string $databaseClient = 'tableplus';

    public int $thumbnailInterval = 10;

    /**
     * The form as it was last loaded or saved. Telling it apart from the
     * fields says whether the user is editing the form.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $loaded = [];

    public function mount(Dockyard $dockyard): void
    {
        $this->load($dockyard);
    }

    /**
     * A change made elsewhere (`dockyard config`, another window) fills the
     * form again, unless the user is editing it: their edits win until they
     * save or leave the page.
     */
    #[On('native:'.StateChanged::class)]
    public function refreshState(Dockyard $dockyard): void
    {
        $editing = $this->only(array_keys($this->loaded)) !== $this->loaded;

        if (! $editing) {
            $this->load($dockyard);
        }
    }

    public function save(Dockyard $dockyard): void
    {
        $this->validate([
            'httpPort' => ['required', 'integer', 'between:1,65535'],
            'httpsPort' => ['required', 'integer', 'between:1,65535', 'different:httpPort'],
            'editor' => ['required', Rule::enum(Editor::class)],
            'terminal' => ['required', Rule::enum(Terminal::class)],
            'databaseClient' => ['required', Rule::enum(DatabaseClient::class)],
            'thumbnailInterval' => ['required', 'integer', 'between:0,1440'],
        ]);

        $before = $dockyard->settings();

        $after = $this->attempt(fn () => $dockyard->updateSettings([
            'http_port' => $this->httpPort,
            'https_port' => $this->httpsPort,
            'start_router_on_launch' => $this->startRouterOnLaunch,
            'teardown_on_quit' => $this->teardownOnQuit,
            'https_by_default' => $this->httpsByDefault,
            'expose_to_network' => $this->exposeToNetwork,
            'editor' => $this->editor,
            'terminal' => $this->terminal,
            'database_client' => $this->databaseClient,
            'thumbnail_interval' => $this->thumbnailInterval,
        ]), __('Settings saved'));

        if (! $after) {
            return;
        }

        $this->saveOpenAtLogin($dockyard);
        $this->loaded = $this->only(array_keys($this->loaded));

        $network = array_intersect_key($before, array_flip(['http_port', 'https_port', 'expose_to_network']));

        if (array_diff_assoc($network, $after) === []) {
            return;
        }

        // Published ports changed: rewrite every site, and recreate the
        // router when it runs (`router up` rewrites them too).
        if ($dockyard->isRouterRunningNow()) {
            $this->controlRouter(OperationLabel::ApplyingRouterChanges);
        } else {
            $this->controlRouter(OperationLabel::ReloadingCaddyConfiguration);
        }

        $this->dispatch(self::OPERATION_STARTED);
    }

    /**
     * Fill the form with the saved settings.
     */
    private function load(Dockyard $dockyard): void
    {
        $settings = $dockyard->settings();

        $this->fill([
            'httpPort' => $settings['http_port'],
            'httpsPort' => $settings['https_port'],
            'openAtLogin' => $dockyard->opensAtLogin(),
            'startRouterOnLaunch' => $settings['start_router_on_launch'],
            'teardownOnQuit' => $settings['teardown_on_quit'],
            'httpsByDefault' => $settings['https_by_default'],
            'exposeToNetwork' => $settings['expose_to_network'],
            'editor' => $dockyard->editor()->value,
            'terminal' => $dockyard->terminalApp()->value,
            'databaseClient' => $dockyard->databaseClient()->value,
            'thumbnailInterval' => $settings['thumbnail_interval'],
        ]);

        $this->loaded = $this->only(['httpPort', 'httpsPort', 'openAtLogin', 'startRouterOnLaunch', 'teardownOnQuit', 'httpsByDefault', 'exposeToNetwork', 'editor', 'terminal', 'databaseClient', 'thumbnailInterval']);
    }

    /**
     * Ask macOS to open Dockyard at login, or not, when that changed. The
     * box then says what macOS keeps, also when it refused.
     */
    private function saveOpenAtLogin(Dockyard $dockyard): void
    {
        if ($dockyard->canOpenAtLogin() && $this->openAtLogin !== $dockyard->opensAtLogin()) {
            $this->attempt(fn () => $dockyard->openAtLogin($this->openAtLogin));
        }

        $this->openAtLogin = $dockyard->opensAtLogin();
    }

    public function render(Dockyard $dockyard): View
    {
        return view('livewire.settings.preferences', [
            'canOpenAtLogin' => $dockyard->canOpenAtLogin(),
            'editors' => Editor::cases(),
            'terminals' => Terminal::cases(),
            'databaseClients' => DatabaseClient::cases(),
        ]);
    }
}
