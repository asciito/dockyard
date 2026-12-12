<?php

namespace App\Livewire;

use App\Desktop\FilePicker;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationLabel;
use App\Livewire\Concerns\InteractsWithDesktop;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * What the main window shows while the registry database cannot be read
 * (docs/diseno/patrones.md#recuperar-la-base-del-registro): restore a copy
 * or start with an empty registry. Once it can be read, back to the projects.
 */
#[Layout('layouts.recovery')]
class RegistryRecovery extends Component
{
    use InteractsWithDesktop;

    public bool $confirmingStartOver = false;

    public function mount(Dockyard $dockyard): void
    {
        if ($dockyard->registryProblem() === null) {
            $this->redirectRoute('projects.index', navigate: true);
        }
    }

    public function restore(Dockyard $dockyard, FilePicker $picker): void
    {
        if (! $this->runningInNativeApp()) {
            $this->notify(__('The native file picker is only available inside the app. Restore the copy by hand, as the persistence documentation explains.'), 'info');

            return;
        }

        $copy = $picker->file(__('Select the copy of the Dockyard database'), __('Restore'));

        if ($copy === null) {
            return;
        }

        $aside = $this->attempt(fn () => $dockyard->restoreRegistryFile($copy));

        if ($aside !== null) {
            $this->recovered(__('Copy restored'), $aside);
        }
    }

    public function startOver(Dockyard $dockyard): void
    {
        $aside = $this->attempt(fn () => $dockyard->startRegistryFileOver());

        if ($aside !== null) {
            $this->confirmingStartOver = false;
            $this->recovered(__('Empty registry created'), $aside);
        }
    }

    public function render(Dockyard $dockyard): View
    {
        return view('livewire.registry-recovery', [
            'problem' => $dockyard->registryProblem(),
            'database' => PathMask::mask($dockyard->registryDatabase()),
        ])->title(__('Recover the database'));
    }

    /**
     * Say where the damaged database was kept, rewrite the sites and the
     * add-on composes from the recovered registry in the background, and
     * go back to the projects.
     */
    private function recovered(string $heading, string $aside): void
    {
        $this->controlRouter(OperationLabel::ReloadingCaddyConfiguration);
        $this->notify(__('The damaged database was kept in :path.', ['path' => $aside]), heading: $heading);
        $this->redirectRoute('projects.index', navigate: true);
    }
}
