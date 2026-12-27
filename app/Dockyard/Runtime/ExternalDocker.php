<?php

namespace App\Dockyard\Runtime;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Support\BinaryFinder;
use App\Dockyard\Support\Bytes;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\ProgressWriter;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The user's Docker: Docker Desktop, OrbStack, Rancher Desktop or a Colima
 * of theirs. Dockyard uses it as the docker CLI finds it and never installs,
 * stops or resizes it.
 */
class ExternalDocker implements ContainerRuntime
{
    /** How long a Colima of the user's may take to start, in seconds. */
    private const COLIMA_START_TIMEOUT = 600;

    /**
     * @param  list<string>  $searchPaths  where colima and the tools it calls are looked up (config dockyard.search_paths)
     */
    public function __construct(
        private readonly Docker $docker,
        private readonly DockerContext $context,
        private readonly Host $host,
        private readonly ColimaBinary $colima,
        private readonly array $searchPaths,
    ) {}

    /**
     * Nothing: docker finds the user's engine on its own.
     */
    public function dockerEnvironment(): array
    {
        return [];
    }

    /**
     * What a Colima of the user's mounts, from its colima.yaml (its home
     * when the list is empty, as Colima does). Other engines keep the list
     * where Dockyard cannot read it, so it is not known.
     */
    public function sharedFolders(): ?array
    {
        $config = $this->colimaConfig();

        if ($config === null) {
            return null;
        }

        $mounts = is_array($config['mounts'] ?? null) ? $config['mounts'] : [];
        $locations = array_values(array_filter(array_map(
            fn (mixed $mount) => is_array($mount) && is_string($mount['location'] ?? null) ? rtrim(HomeDirectory::expand($mount['location']), '/') : null,
            $mounts,
        )));

        return $locations === [] ? [HomeDirectory::user()] : $locations;
    }

    /**
     * A Colima of the user's only does with `mountInotify`, off by default.
     * The other engines do it on their own.
     */
    public function reportsFileChanges(): bool
    {
        $config = $this->colimaConfig();

        return $config === null || ($config['mountInotify'] ?? false) === true;
    }

    /**
     * The colima.yaml of the user's Colima, or null when their Docker is
     * another engine or the file is not valid.
     *
     * @return array<array-key, mixed>|null
     */
    private function colimaConfig(): ?array
    {
        $folder = $this->context->colimaFolder();

        if ($folder === null) {
            return null;
        }

        try {
            $config = Yaml::parseFile($folder.'/colima.yaml');
        } catch (ParseException) {
            return null;
        }

        return is_array($config) ? $config : [];
    }

    public function notAnswering(): Message
    {
        return self::userDockerNotAnswering();
    }

    /**
     * What to tell the user when their Docker does not answer, also said by
     * Docker when it has no runtime to ask.
     */
    public static function userDockerNotAnswering(): Message
    {
        return new Message('Docker is not responding. Start Docker Desktop, OrbStack or Colima and try again.');
    }

    /**
     * Open the user's engine, recognised by the Docker context in use: the
     * app of Docker Desktop, OrbStack or Rancher Desktop with `open -ga`,
     * which returns at once, or `colima start` with the profile of the
     * user's Colima, which returns once its Docker answers. An engine it
     * does not know is not opened.
     */
    public function wake(?callable $output = null): void
    {
        $engine = $this->context->engine();

        if ($engine === DockerEngine::Colima) {
            $this->startColima($output);

            return;
        }

        $application = $engine?->application();

        if ($application !== null && ! $this->host->openInBackground($application)) {
            throw new DockyardException(':engine could not be opened. Open it yourself and Dockyard will go on.', ['engine' => $engine->value]);
        }
    }

    public function wakingMessage(): ?Message
    {
        $engine = $this->context->engine();

        return $engine === null ? null : new Message('Opening :engine…', ['engine' => $engine->value]);
    }

    /**
     * Whether this Docker can run Dockyard: it answers and has the Compose
     * and Buildx plugins. Finding one never changes the mode.
     */
    public function isUsable(): bool
    {
        return $this->docker->available()
            && $this->docker->hasPlugin('compose')
            && $this->docker->hasPlugin('buildx');
    }

    /**
     * `colima start <profile>` with the user's own Colima home, as the user
     * would run it: its machine, its settings.
     *
     * @throws DockyardException when Colima is missing, fails to start or times out
     */
    private function startColima(?callable $output): void
    {
        $folder = (string) $this->context->colimaFolder();
        $result = $this->colima($folder, ['start', basename($folder)], self::COLIMA_START_TIMEOUT, $output);

        if ($result->failed()) {
            throw DockyardException::commandFailed('Colima could not start your machine', $result);
        }
    }

    /**
     * Run the user's colima with its Colima home ($folder is the profile's).
     * A command that fails does not throw (check the result); one that runs
     * past $timeout seconds does.
     *
     * @param  list<string>  $arguments
     *
     * @throws DockyardException when Colima is missing or times out
     */
    private function colima(string $folder, array $arguments, int $timeout, ?callable $output): ProcessResult
    {
        try {
            return Process::env([
                'COLIMA_HOME' => dirname($folder),
                'LIMA_HOME' => false,
                'DOCKER_HOST' => false,
                'DOCKER_CONTEXT' => false,
                // The app opened from the Finder has no shell PATH, and Colima calls limactl and docker by name.
                'PATH' => implode(PATH_SEPARATOR, array_unique([...$this->searchPaths, ...BinaryFinder::SYSTEM_PATH])),
                'HOME' => HomeDirectory::user(),
            ])
                ->path(HomeDirectory::user())
                ->timeout($timeout)
                ->run([$this->colima->path(), ...$arguments], ProgressWriter::forProcess($output));
        } catch (ProcessTimedOutException) {
            throw DockyardException::timedOut('colima '.implode(' ', $arguments), $timeout, 'Colima');
        }
    }

    /**
     * The CPUs and memory the engine gives its containers, or null when it
     * does not answer. The memory is rounded to whole GB: the kernel keeps
     * some, so an engine given 4 GB says a little less.
     *
     * @return array{cpus: int, memory: int}|null
     */
    public function capacity(): ?array
    {
        try {
            $info = $this->docker->engineInfo();
        } catch (DockyardException) {
            return null;
        }

        return [
            'cpus' => (int) ($info['NCPU'] ?? 0),
            'memory' => (int) round(((int) ($info['MemTotal'] ?? 0)) / Bytes::PER_GB),
        ];
    }
}
