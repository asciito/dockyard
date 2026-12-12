<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Settings;
use App\Dockyard\Support\FolderPath;
use App\Dockyard\Support\Message;

/**
 * The two container runtimes and which one is in use: the mode saved in
 * config.json, read each time, since creating or deleting the machine
 * changes it while the app runs.
 */
class Runtimes
{
    public function __construct(
        private readonly Docker $docker,
        private readonly Settings $settings,
        private readonly ExternalDocker $external,
        private readonly ManagedColima $managed,
    ) {}

    public function current(): ContainerRuntime
    {
        return match ($this->settings->runtimeMode()) {
            RuntimeMode::External => $this->external,
            RuntimeMode::Managed => $this->managed,
        };
    }

    /**
     * Make Docker answer: when it does not, wake the runtime in use and wait
     * for it, $timeout seconds at most. $step hears what is being done
     * («Opening Docker Desktop…», «Waiting for Docker…»), for the launch
     * layer; $output, what the engine prints.
     *
     * @param  (callable(Message): void)|null  $step
     *
     * @throws DockyardException when it could not be launched, at once, or when Docker did not answer in time
     */
    public function wake(int $timeout, ?callable $step = null, ?callable $output = null): void
    {
        if ($this->docker->available()) {
            return;
        }

        $runtime = $this->current();
        $waking = $runtime->wakingMessage();

        if ($waking !== null && $step !== null) {
            $step($waking);
        }

        $runtime->wake($output);

        if ($step !== null) {
            $step(new Message('Waiting for Docker…'));
        }

        if (! $this->docker->waitUntilAvailable($timeout)) {
            throw new DockyardException('Docker did not answer within :minutes minutes.', ['minutes' => (int) ceil($timeout / 60)]);
        }
    }

    public function external(): ExternalDocker
    {
        return $this->external;
    }

    public function managed(): ManagedColima
    {
        return $this->managed;
    }

    /**
     * Whether Docker can see the folder $path: it is one of the folders the
     * engine shares, or inside one. A folder counts as seen when the engine
     * does not say what it shares.
     */
    public function sees(string $path): bool
    {
        $folders = $this->current()->sharedFolders();

        if ($folders === null) {
            return true;
        }

        $path = FolderPath::normalize($path);

        foreach ($folders as $folder) {
            $folder = FolderPath::normalize($folder);

            if ($path === $folder || str_starts_with($path, rtrim($folder, '/').'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Why a project in $path would start with its folder empty.
     */
    public static function unsharedFolder(string $path): Message
    {
        return new Message('Docker cannot see :path: it is not among the folders its engine shares, so the containers would find it empty. Move the project into your home folder, or share that folder in the settings of the engine.', ['path' => $path]);
    }
}
