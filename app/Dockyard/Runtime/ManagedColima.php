<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Hardware;
use App\Dockyard\Settings;
use App\Dockyard\Support\BinaryFinder;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Dockyard\Support\ProgressWriter;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Dockyard's own Docker: a Colima machine with the `dockyard` profile and
 * its state in the Dockyard home. Dockyard creates, starts, stops and
 * deletes it; nothing of it shows in the user's `colima list`, `docker ps`
 * or `docker context ls`, and it never changes the user's Docker context
 * or ~/.ssh/config.
 *
 * Colima's options were checked with `colima start --help` of Colima
 * 0.10.3. The VM type and the mount type cannot change once the machine
 * exists; they are passed on every start all the same.
 */
class ManagedColima implements ContainerRuntime
{
    private const CREATE_TIMEOUT = 1800;

    private const START_TIMEOUT = 600;

    private const STOP_TIMEOUT = 300;

    /**
     * @param  list<string>  $searchPaths  where colima and docker are looked up (config dockyard.search_paths)
     * @param  list<string>  $pluginPaths  where docker finds the plugins Homebrew installs
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly Settings $settings,
        private readonly Hardware $hardware,
        private readonly ColimaBinary $binary,
        private readonly string $profile,
        private readonly array $searchPaths,
        private readonly array $pluginPaths,
    ) {}

    /**
     * The machine's socket and Dockyard's own docker config. The user's
     * DOCKER_CONTEXT would point docker elsewhere, so it is removed.
     *
     * @return array<string, string|false>
     */
    public function dockerEnvironment(): array
    {
        return [
            'DOCKER_HOST' => 'unix://'.$this->socket(),
            'DOCKER_CONFIG' => $this->paths->dockerConfig(),
            'DOCKER_CONTEXT' => false,
        ];
    }

    /**
     * What the machine mounts, as it was created; before that, what it
     * would mount.
     *
     * @return list<string>
     */
    public function sharedFolders(): array
    {
        return $this->settings->machineMounts() ?: $this->fixedFolders();
    }

    /**
     * The machine is made without Colima's `--mount-inotify`.
     */
    public function reportsFileChanges(): bool
    {
        return false;
    }

    public function notAnswering(): Message
    {
        return new Message('The Dockyard machine is not running. Open Dockyard to start it.');
    }

    /**
     * The socket of the machine's Docker.
     */
    private function socket(): string
    {
        return $this->paths->machineSocket($this->profile);
    }

    /**
     * What Colima says about the machine. Unknown when Colima is missing,
     * fails or does not answer in time; missing when it has no machine with
     * this profile.
     */
    public function status(): MachineStatus
    {
        try {
            $result = $this->colima(['list', '--json'], timeout: 15);
        } catch (DockyardException) {
            return new MachineStatus(MachineState::Unknown);
        }

        if ($result->failed()) {
            return new MachineStatus(MachineState::Unknown);
        }

        foreach (array_filter(explode("\n", $result->output())) as $line) {
            $row = json_decode($line, true);

            if (is_array($row) && ($row['name'] ?? null) === $this->profile) {
                return MachineStatus::fromColima($row);
            }
        }

        return new MachineStatus(MachineState::Missing);
    }

    /**
     * Whether the user stopped the machine from Dockyard: then it is not
     * down by accident.
     */
    public function isStoppedOnPurpose(): bool
    {
        return is_file($this->paths->machineStopped());
    }

    /**
     * Create the machine with $resources, start it and use it from then on.
     * It goes ahead only when Colima says there is no machine: when Colima
     * does not answer, the machine may exist with the user's images and
     * volumes, so nothing is started or deleted. When it fails or times out,
     * nothing is saved and what Colima left half made is deleted.
     *
     * @throws DockyardException when the resources do not fit this Mac, the machine exists, Colima does not answer or Colima fails or times out
     */
    public function create(Resources $resources, ?callable $output = null): void
    {
        $resources->assertFits($this->hardware);

        $state = $this->status()->state;

        if ($state === MachineState::Unknown) {
            throw new DockyardException('Colima did not answer, so Dockyard cannot tell whether its machine exists: nothing was created or deleted.');
        }

        if ($state !== MachineState::Missing) {
            throw new DockyardException('The Dockyard machine already exists.');
        }

        $mounts = $this->fixedFolders();
        $this->prepareDockerConfig();

        try {
            $result = $this->colima($this->startArguments($resources, $mounts), self::CREATE_TIMEOUT, $output);
        } catch (DockyardException $failure) {
            $this->deleteHalfMade();

            throw $failure;
        }

        if ($result->failed()) {
            $this->deleteHalfMade();

            throw DockyardException::commandFailed('Colima could not create the Dockyard machine', $result);
        }

        $this->settings->useMachine($resources, $mounts);
        @unlink($this->paths->machineStopped());
    }

    /**
     * Start the machine with the values in config.json and wait until its
     * Docker answers (Colima returns once it does).
     *
     * @throws DockyardException when there is no machine or Colima fails
     */
    public function start(?callable $output = null): void
    {
        $resources = $this->settings->machineResources()
            ?? throw new DockyardException('The Dockyard machine has not been created.');

        if ($this->status()->state === MachineState::Missing) {
            throw new DockyardException('The Dockyard machine no longer exists: it was deleted outside Dockyard. Create it again from Settings.');
        }

        $this->prepareDockerConfig();
        $result = $this->colima($this->startArguments($resources, $this->sharedFolders()), self::START_TIMEOUT, $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed('Colima could not start the Dockyard machine', $result);
        }

        @unlink($this->paths->machineStopped());
    }

    /**
     * Start the machine, as Dockyard does every time it opens. Colima
     * returns once its Docker answers.
     *
     * @throws DockyardException when there is no machine or Colima fails
     */
    public function wake(?callable $output = null): void
    {
        $this->start($output);
    }

    public function wakingMessage(): Message
    {
        return new Message('Starting the Dockyard machine…');
    }

    /**
     * Stop the machine and leave the mark that it was on purpose. What
     * runs on it is stopped first by the caller (Dockyard::stopMachine()).
     *
     * @throws DockyardException when Colima fails
     */
    public function stop(?callable $output = null): void
    {
        $result = $this->colima(['stop', $this->profile], self::STOP_TIMEOUT, $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed('Colima could not stop the Dockyard machine', $result);
        }

        PrivateFile::create($this->paths->machineStopped());
    }

    /**
     * Start the machine again with $resources, sharing $mounts (null: what
     * it shares now) and always the folders it cannot do without
     * (fixedFolders()). It is stopped
     * first; what runs on it is stopped by the caller. A folder that is not
     * the full path of an existing directory, or that has a colon, is
     * refused before the machine stops (assertShareable()). config.json changes only once it
     * starts: when it does not, or times out, it is started again with the
     * values it had, and the failure says whether it came back or is left
     * stopped.
     *
     * @param  list<string>|null  $mounts
     *
     * @throws DockyardException when the values do not fit this Mac, a folder cannot be shared, there is no machine or Colima fails or times out
     */
    public function reconfigure(Resources $resources, ?array $mounts, ?callable $output = null): void
    {
        $previous = $this->settings->machineResources()
            ?? throw new DockyardException('The Dockyard machine has not been created.');
        $previousMounts = $this->sharedFolders();
        $mounts ??= $previousMounts;
        $this->assertShareable($mounts);
        $mounts = array_values(array_unique([...$this->fixedFolders(), ...$mounts]));

        $resources->assertFits($this->hardware, $previous->disk);

        $this->stop($output);

        try {
            try {
                $this->prepareDockerConfig();
                $result = $this->colima($this->startArguments($resources, $mounts), self::START_TIMEOUT, $output);
            } catch (Throwable $failure) {
                $cameBack = $this->startWithPrevious($previous, $previousMounts, $output);

                if (! $failure instanceof DockyardException) {
                    throw $failure;
                }

                throw new DockyardException($cameBack
                    ? new Message('The Dockyard machine did not start with the new values, so it is back on the previous ones. :problem', ['problem' => $failure->reason])
                    : new Message('The Dockyard machine did not start with the new values, nor again with the previous ones, so it is stopped. :problem', ['problem' => $failure->reason]), previous: $failure);
            }

            if ($result->failed()) {
                throw DockyardException::commandFailed($this->startWithPrevious($previous, $previousMounts, $output)
                    ? new Message('Colima could not start the Dockyard machine with the new values, so it is back on the previous ones')
                    : new Message('Colima could not start the Dockyard machine with the new values, nor again with the previous ones, so it is stopped'), $result);
            }

            $this->settings->useMachine($resources, $mounts);
        } finally {
            @unlink($this->paths->machineStopped());
        }
    }

    /**
     * Delete the machine with its containers, images and volumes, and go
     * back to the user's Docker.
     *
     * @throws DockyardException when Colima fails
     */
    public function delete(?callable $output = null): void
    {
        $result = $this->colima(['delete', $this->profile, '--force', '--data'], self::STOP_TIMEOUT, $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed('Colima could not delete the Dockyard machine', $result);
        }

        $this->settings->forgetMachine();
        @unlink($this->paths->machineStopped());
    }

    /**
     * Delete what a `colima start` that failed or timed out while creating
     * the machine left half made. Its own failure is not reported: the
     * creation's is the one that matters.
     */
    private function deleteHalfMade(): void
    {
        try {
            $this->colima(['delete', $this->profile, '--force', '--data'], self::STOP_TIMEOUT);
        } catch (DockyardException) {
            // The creation's failure is the one reported.
        }
    }

    /**
     * Start the machine again with the values it had before reconfigure()
     * tried new ones, and say whether it came back. Its own failure or
     * timeout is not thrown: the failure of the new values is the one
     * reported.
     *
     * @param  list<string>  $mounts
     */
    private function startWithPrevious(Resources $resources, array $mounts, ?callable $output): bool
    {
        try {
            return $this->colima($this->startArguments($resources, $mounts), self::START_TIMEOUT, $output)->successful();
        } catch (DockyardException) {
            return false;
        }
    }

    /**
     * Refuse a folder Colima cannot share as `<folder>:w`: one that is not a
     * full path, that has a colon or, unless the machine already shares it
     * (its disk may be unplugged), that is not an existing directory.
     *
     * @param  list<string>  $mounts
     *
     * @throws DockyardException
     */
    public function assertShareable(array $mounts): void
    {
        $shared = $this->sharedFolders();

        foreach ($mounts as $mount) {
            $exists = in_array($mount, $shared, true) || is_dir($mount);

            if (! str_starts_with($mount, '/') || str_contains($mount, ':') || ! $exists) {
                throw new DockyardException('The Dockyard machine cannot share [:path]: it must be the full path of a folder that exists, without a colon.', ['path' => $mount]);
            }
        }
    }

    /**
     * The folders the machine always shares and that cannot be taken out:
     * the user's home, writable, and the Dockyard home when it is outside
     * it (DOCKYARD_HOME), or the router would not see its own files. Colima
     * mounts the home only while it is given no folders, so it is in the
     * list too. A new machine shares these and nothing else.
     *
     * @return list<string>
     */
    public function fixedFolders(): array
    {
        $userHome = HomeDirectory::user();
        $dockyardHome = $this->paths->home();
        $mounts = [$userHome];

        if ($dockyardHome !== $userHome && ! str_starts_with($dockyardHome, $userHome.'/')) {
            $mounts[] = $dockyardHome;
        }

        return $mounts;
    }

    /**
     * `colima start` with every option the machine is made with.
     *
     * @param  list<string>  $mounts
     * @return list<string>
     */
    private function startArguments(Resources $resources, array $mounts): array
    {
        $arguments = [
            'start', $this->profile,
            '--runtime', 'docker',
            '--arch', 'aarch64',
            '--cpus', (string) $resources->cpus,
            '--memory', (string) $resources->memory,
            '--disk', (string) $resources->disk,
            '--activate=false',
            '--ssh-config=false',
            '--vm-type', 'vz',
            '--mount-type', 'virtiofs',
        ];

        foreach ($mounts as $mount) {
            $arguments = [...$arguments, '--mount', $mount.':w'];
        }

        // Rosetta runs images built for Intel; without it, Colima emulates them.
        if ($this->hardware->hasRosetta()) {
            $arguments[] = '--vz-rosetta';
        }

        return $arguments;
    }

    /**
     * Dockyard's own docker config, which tells docker where Homebrew puts
     * the Compose and Buildx plugins. What else is in it (the context Colima
     * adds) is kept.
     */
    private function prepareDockerConfig(): void
    {
        $file = $this->paths->dockerConfigFile();
        $config = JsonFile::read($file);

        if (($config['cliPluginsExtraDirs'] ?? null) !== $this->pluginPaths) {
            JsonFile::write($file, [...$config, 'cliPluginsExtraDirs' => $this->pluginPaths]);
        }
    }

    /**
     * Run colima with the machine's state folders, so it never touches the
     * user's machines or Docker config. A command that fails does not throw
     * (check the result); one that runs past $timeout seconds does.
     *
     * @param  list<string>  $arguments
     *
     * @throws DockyardException when Colima is not installed or times out
     */
    private function colima(array $arguments, int $timeout, ?callable $output = null): ProcessResult
    {
        try {
            return Process::env($this->environment())
                ->path(HomeDirectory::user())
                ->timeout($timeout)
                ->run([$this->binary->path(), ...$arguments], ProgressWriter::forProcess($output));
        } catch (ProcessTimedOutException) {
            throw DockyardException::timedOut('colima '.implode(' ', $arguments), $timeout, 'Colima');
        }
    }

    /**
     * @return array<string, string|false>
     */
    private function environment(): array
    {
        return [
            'COLIMA_HOME' => $this->paths->colimaHome(),
            'LIMA_HOME' => $this->paths->limaHome(),
            'DOCKER_CONFIG' => $this->paths->dockerConfig(),
            'DOCKER_HOST' => false,
            'DOCKER_CONTEXT' => false,
            // The app opened from the Finder has no shell PATH, and Colima calls limactl and docker by name.
            'PATH' => implode(PATH_SEPARATOR, array_unique([...$this->searchPaths, ...BinaryFinder::SYSTEM_PATH])),
            'HOME' => HomeDirectory::user(),
        ];
    }
}
