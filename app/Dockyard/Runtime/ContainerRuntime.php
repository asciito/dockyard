<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Message;

/**
 * The Docker Dockyard talks to: the user's (ExternalDocker) or Dockyard's
 * own machine (ManagedColima). The two are the only thing in Dockyard that
 * has two versions. Which one is in use comes from the
 * mode in config.json, each time it is asked.
 */
interface ContainerRuntime
{
    /**
     * Variables every docker command needs to reach this Docker. A variable
     * set to false is removed from the environment the command inherits.
     *
     * @return array<string, string|false>
     */
    public function dockerEnvironment(): array;

    /**
     * The folders of this Mac the engine shares with its containers, or
     * null when there is no way to tell. A project outside them would start
     * with an empty folder.
     *
     * @return list<string>|null
     */
    public function sharedFolders(): ?array;

    /**
     * Whether a file changed on this Mac is an event inside the containers,
     * which is what Vite waits for to reload. Without it, a service has to
     * look at the files itself. True when there is no way to tell.
     */
    public function reportsFileChanges(): bool;

    /**
     * What to tell the user when Docker does not answer.
     */
    public function notAnswering(): Message;

    /**
     * Open this Docker so it starts answering, as Dockyard does when it
     * opens. Some engines return before Docker
     * answers: the caller waits for it (Runtimes::wake()). An engine it does
     * not know is not opened at all.
     *
     * @throws DockyardException when it could not be launched: the binary is missing, there is no machine or its command failed
     */
    public function wake(?callable $output = null): void;

    /**
     * What wake() does, as the launch layer says it («Opening Docker
     * Desktop…»), or null when it opens nothing and only waits.
     */
    public function wakingMessage(): ?Message;
}
