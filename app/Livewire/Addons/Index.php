<?php

namespace App\Livewire\Addons;

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Host\DatabaseClient;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Operations\OperationType;
use App\Dockyard\Support\RunState;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\Livewire\Concerns\ShowsDockerCallout;
use App\Livewire\Concerns\ShowsPendingAdds;
use App\Models\Addon;
use App\View\InlineCode;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Add-ons: databases, Redis, S3 and mail shared by every project. The page
 * holds the list, with a card per add-on and per add-on being added, and
 * the catalog while there is none. Adding one (Addons\Create), its side
 * panel (Addons\Manage) and opening it in the database client (Addons\OpenInClient) are
 * components of their own.
 */
class Index extends Component
{
    use InteractsWithDesktop;
    use ShowsDockerCallout;
    use ShowsPendingAdds;

    /**
     * Sent by the dialog, the panel and its sections when they change an
     * add-on or start an operation on it, for the page and the panel to
     * show it at once.
     */
    public const CHANGED = 'addon-changed';

    /**
     * The database client chosen in Settings, read once when the page opens
     * so the polls do not read the settings (interfaz.md, «Cuánto
     * cuesta un render»).
     */
    #[Locked]
    public string $databaseClient = '';

    /** The add-on whose side panel is open, by key. */
    #[Url(as: 'addon', except: null)]
    public ?string $selected = null;

    public function mount(Dockyard $dockyard): void
    {
        $this->selected = $this->selected !== null ? $dockyard->addon($this->selected)?->key : null;
        $this->databaseClient = $dockyard->databaseClient()->value;
    }

    /**
     * Open the side panel of an add-on.
     */
    public function manage(string $key, Dockyard $dockyard): void
    {
        $this->selected = $dockyard->addon($key)?->key;
    }

    /**
     * The panel closed, or its add-on is gone: drop it.
     */
    #[On(Manage::CLOSED)]
    public function closePanel(): void
    {
        $this->selected = null;
    }

    /**
     * The dialog or the panel changed an add-on or started an operation:
     * show it on its card.
     */
    #[On(self::CHANGED)]
    public function showChange(): void {}

    public function start(string $key): void
    {
        $this->control($key, OperationLabel::Starting);
    }

    public function stop(string $key): void
    {
        $this->control($key, OperationLabel::Stopping);
    }

    public function restart(string $key): void
    {
        $this->control($key, OperationLabel::Restarting);
    }

    public function render(Dockyard $dockyard, Operations $operations): View
    {
        $docker = $dockyard->isDockerAvailable();
        $client = DatabaseClient::from($this->databaseClient);
        $cards = $dockyard->addons()->map(fn (Addon $addon) => $this->card($dockyard, $operations, $addon, $docker, $client));
        $pending = $this->pending($dockyard, $operations);
        $busy = $cards->contains('busy', true) || $pending->contains('busy', true);

        return view('livewire.addons.index', [
            'cards' => $cards,
            'client' => $client->label(),
            'pending' => $pending,
            'types' => AddonType::cases(),
            'dockerAvailable' => $docker,
            'dockerCallout' => $docker ? null : $this->dockerCallout($dockyard, $operations),
            'managed' => $this->selected !== null && $cards->has($this->selected) ? $this->selected : null,
            'poll' => $this->listPoll($busy),
            'description' => InlineCode::sentence('Databases, Redis, S3 and mail for all your projects, on the :network network.', [
                'network' => $dockyard->sharedNetwork(),
            ], class: 'font-mono text-code-inline text-ink'),
            'openCreate' => Create::OPEN,
            'openInClient' => OpenInClient::OPEN,
        ])->title(__('Add-ons'));
    }

    /**
     * Start, stop or restart an add-on in the background.
     */
    private function control(string $key, OperationLabel $label): void
    {
        if (app(Dockyard::class)->addon($key) !== null) {
            $this->controlAddon($key, $label);
        }
    }

    /**
     * What the card of an add-on shows.
     *
     * @return array{addon: Addon, state: RunState, note: ?string, busy: bool, working: ?string, failure: ?string, ports: array<string, string>, opensInClient: bool, opensConsole: bool, lifecycle: bool}
     */
    private function card(Dockyard $dockyard, Operations $operations, Addon $addon, bool $docker, DatabaseClient $client): array
    {
        $status = $dockyard->addonStatus($addon);
        $state = $status->state;
        $operation = $operations->state(OperationKey::addon($addon->key));
        $ports = [];

        foreach ($addon->type->ports() as $role => $containerPort) {
            $label = __($addon->type->portLabels()[$role] ?? $role);
            $ports[$label] = "{$addon->name}:{$containerPort} · 127.0.0.1:{$addon->ports[$role]}";
        }

        return [
            'addon' => $addon,
            'state' => $state,
            'note' => $status->addonNote(),
            'busy' => $operation->running,
            'working' => $operation->running ? $operation->labelText() : null,
            'failure' => $operation->failure(),
            'ports' => $ports,
            'opensInClient' => $client->opens($addon->type) && $state->isRunning(),
            'opensConsole' => $dockyard->addonWebUrl($addon) !== null && $state->isRunning(),
            'lifecycle' => $docker && ! $operation->running,
        ];
    }

    protected function pendingType(): OperationType
    {
        return OperationType::Addon;
    }

    /**
     * Whether an add-on has $name as its name or its key.
     */
    protected function isAdded(Dockyard $dockyard, string $name): bool
    {
        return $dockyard->addon($name) !== null || $dockyard->addonNamed($name) !== null;
    }
}
