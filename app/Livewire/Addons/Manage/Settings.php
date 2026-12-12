<?php

namespace App\Livewire\Addons\Manage;

use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationLabel;
use App\Livewire\Addons\Index;
use App\Models\Addon;
use App\View\InlineCode;
use Illuminate\Contracts\View\View;

/**
 * The Settings section: starting the add-on when Dockyard opens, its name,
 * version, ports and credentials, and resetting its data.
 */
class Settings extends Section
{
    public string $editName = '';

    public string $editVersion = '';

    /** @var array<string, int|string> */
    public array $editPorts = [];

    /** @var array<string, string> */
    public array $editCredentials = [];

    public bool $confirmingReset = false;

    public function mount(): void
    {
        $this->fillForm($this->addon());
    }

    /**
     * Save the settings. A running add-on restarts in the background to
     * take them; a stopped one takes them when it starts.
     */
    public function save(Dockyard $dockyard): void
    {
        $this->validate([
            'editName' => ['required', 'string', 'max:63'],
            'editVersion' => ['required', 'string', 'max:128'],
            'editPorts.*' => ['required', 'integer', 'min:1', 'max:65535'],
            'editCredentials.*' => ['required', 'string', 'max:128'],
        ]);

        $running = ! $dockyard->addonStatus($this->addon())->state->isStopped();

        $saved = $this->attempt(fn () => $dockyard->updateAddon($this->addon, [
            'name' => $this->editName,
            'version' => $this->editVersion,
            'ports' => array_map('intval', $this->editPorts),
            'credentials' => $this->editCredentials,
        ]));

        if (! $saved instanceof Addon) {
            return;
        }

        $this->forgetAddon();
        $this->fillForm($saved);

        if ($running) {
            $this->operateOnAddon(OperationLabel::ApplyingChanges);

            return;
        }

        $this->notify(__('Changes saved'));
        $this->dispatch(Index::CHANGED);
    }

    /**
     * Mark or unmark the add-on to start when Dockyard opens. Saved at once,
     * apart from the form: it only writes the registry.
     */
    public function toggleStartOnLaunch(Dockyard $dockyard): void
    {
        $this->attempt(fn () => $dockyard->startAddonOnLaunch($this->addon, ! $this->addon()->start_on_launch));
        $this->forgetAddon();
    }

    public function resetData(): void
    {
        $this->confirmingReset = false;
        $this->operateOnAddon(OperationLabel::ResettingData);
    }

    public function render(Dockyard $dockyard): View
    {
        $addon = $this->addon();
        $labels = $addon->type->portLabels();
        $several = count($addon->type->ports()) > 1;

        return view('livewire.addons.manage.settings', [
            'model' => $addon,
            'versions' => array_values(array_unique([...$addon->type->versions(), $addon->version])),
            'ports' => collect($addon->type->ports())
                ->mapWithKeys(fn (int $port, string $role) => [
                    $role => $several ? __('Port on your Mac · :label', ['label' => __($labels[$role] ?? $role)]) : __('Port on your Mac'),
                ])
                ->all(),
            'credentials' => array_map(fn (string $label) => __($label), $addon->type->credentialFields()),
            'stopped' => $dockyard->addonStatus($addon)->state->isStopped(),
            'canReset' => $dockyard->isDockerAvailable() && ! $this->busy,
            'resetDescription' => InlineCode::sentence('Deletes the :volume volume and starts again empty.', ['volume' => $addon->volume()]),
            'poll' => $this->poll(),
        ]);
    }

    private function fillForm(Addon $addon): void
    {
        $this->editName = $addon->name;
        $this->editVersion = $addon->version;
        $this->editPorts = $addon->ports;
        $this->editCredentials = array_intersect_key($addon->credentials, $addon->type->credentialFields());
    }
}
