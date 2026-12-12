<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Something Dockyard shows changed: a registry, setting or operation file
 * under ~/.dockyard, or a container. The supervisor broadcasts it to every
 * window of the app, and each Livewire component re-renders on
 * `native:App\Events\StateChanged`.
 */
class StateChanged implements ShouldBroadcastNow
{
    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel('nativephp')];
    }
}
