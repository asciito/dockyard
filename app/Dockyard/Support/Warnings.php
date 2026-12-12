<?php

namespace App\Dockyard\Support;

/**
 * Problems that do not stop what the domain was asked to do, such as a
 * cancelled trust dialog after the project started. The domain adds them
 * while it works; the command that ran it shows them and reports them to
 * its operation. Bound per request or command, so they never leak into
 * the next one.
 */
final class Warnings
{
    /** @var list<Message> */
    private array $messages = [];

    public function add(Message $message): void
    {
        $this->messages[] = $message;
    }

    /**
     * Every warning added so far, which are then forgotten.
     *
     * @return list<Message>
     */
    public function pull(): array
    {
        $messages = $this->messages;
        $this->messages = [];

        return $messages;
    }
}
