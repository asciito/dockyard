<?php

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * The Settings page. It holds no state and does not poll: each part is a
 * component of its own that refreshes by itself. Settings\Environment checks
 * what Dockyard needs and runs the router, the CA and the `dockyard`
 * command; Settings\Preferences is the form; Settings\Maintenance stops
 * everything. The appearance lives in the browser (App\View\Appearance).
 */
class Settings extends Component
{
    public function render(): View
    {
        return view('livewire.settings')->title(__('Settings'));
    }
}
