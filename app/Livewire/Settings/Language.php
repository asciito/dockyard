<?php

namespace App\Livewire\Settings;

use App\Dockyard\Dockyard;
use App\Dockyard\Locale;
use App\Livewire\Concerns\InteractsWithDesktop;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * The language of the interface, saved as soon as it changes. The window then
 * reloads where it was, so all of it, the sidebar included, shows in the new
 * language; the menu bar panel follows on its next refresh.
 */
class Language extends Component
{
    use InteractsWithDesktop;

    /**
     * The browser event that reloads the window and keeps its scroll
     * (resources/js/dock/shell.js).
     */
    public const RELOAD = 'dock-reload';

    public string $locale = Locale::DEFAULT->value;

    public function mount(Dockyard $dockyard): void
    {
        $this->locale = $dockyard->locale()->value;
    }

    public function updatedLocale(Dockyard $dockyard): void
    {
        $saved = $this->attempt(fn () => $dockyard->updateSettings(['locale' => $this->locale]));

        if ($saved) {
            $this->dispatch(self::RELOAD);
        }
    }

    public function render(): View
    {
        return view('livewire.settings.language');
    }
}
