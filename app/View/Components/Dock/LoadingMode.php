<?php

namespace App\View\Components\Dock;

/**
 * When a button shows its spinner.
 */
enum LoadingMode: string
{
    /** While the request of its own `wire:click` runs. */
    case Click = 'click';

    /** While the `wire:submit` of its form runs. */
    case Submit = 'submit';

    /** Always: the view says it is loading. */
    case Always = 'always';

    /** Never. */
    case Never = 'never';
}
