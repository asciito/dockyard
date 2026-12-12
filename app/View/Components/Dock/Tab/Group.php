<?php

namespace App\View\Components\Dock\Tab;

use App\View\Components\Dock\TabGroupContext;
use Closure;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;

/**
 * Holds the selected tab of a <dock:tabs> and shows its <dock:tab.panel>.
 *
 * It wraps the tab list and every panel, wherever they sit in the view (the
 * tabs in a page header or in a flyout's header, the panels below). Its
 * `wire:model` (or `x-model`) is the selected tab's name; with no tab
 * selected, the first one shows.
 */
class Group extends Component
{
    public TabGroupContext $dockTabGroup;

    public function __construct()
    {
        $this->dockTabGroup = new TabGroupContext(
            fn (): ComponentAttributeBag => $this->attributes ?? new ComponentAttributeBag,
        );
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <div
                {{ $attributes }}
                x-data="dockTabGroup"
                data-dock-tab-names="{{ json_encode($dockTabGroup->tabNames()) }}"
                x-modelable="selectedTab"
            >{{ $slot }}</div>
            BLADE;
    }
}
