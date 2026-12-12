<?php

namespace App\Desktop\Supervision;

use App\Dockyard\Dockyard;

/**
 * When the Dockyard machine stops answering without Dockyard having asked
 * (MachineRecovery::isDrop()), start it again, once per drop: only the
 * change from answering to not answering asks for it. A failed attempt
 * waits for the user, or for Docker to answer again. Not while quitting.
 */
class MachineDropRecovery
{
    /** Whether Docker answered in the status published at the last tick; null before one is. */
    private ?bool $dockerAnswered = null;

    public function __construct(
        private readonly Dockyard $dockyard,
    ) {}

    public function tick(bool $quitting): void
    {
        $answers = $this->dockyard->publishedDockerAvailability();

        if ($answers === null) {
            return;
        }

        $dropped = $this->dockerAnswered === true && ! $answers;
        $this->dockerAnswered = $answers;

        if ($dropped && ! $quitting && $this->dockyard->machineDropped()) {
            $this->dockyard->recoverMachineInBackground();
        }
    }
}
