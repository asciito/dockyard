<?php

namespace App\Dockyard\Tools;

use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Projects\ProjectCompose;
use App\Dockyard\Projects\ProjectTerminal;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\TerminalMode;
use App\Models\Project;

/**
 * The tools a project defines itself: the Compose services with the profile
 * `tools`, in its compose file, its project override (compose.dockyard.yml)
 * or the user's custom override. `up` leaves them out, as it does with
 * every profile, and `dockyard tool <service>` runs one with
 * `docker compose run --rm`, on the project's network.
 */
final class ProjectTools
{
    /** The profile that marks a service as a tool. */
    public const PROFILE = 'tools';

    /** Seconds Compose has to resolve the model; it reads files only. */
    private const TIMEOUT = 30;

    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly Docker $docker,
    ) {}

    /**
     * The project's tools, by service name: the user each one runs as when
     * its service sets one, its image (Compose names a built one after the
     * Compose project and the service) and its entrypoint and command.
     *
     * @return array<string, array{user: ?string, image: string, builds: bool, entrypoint: list<string>, command: list<string>}>
     *
     * @throws DockyardException when Compose cannot read the project's files
     */
    public function of(Project $project): array
    {
        $files = $this->compose->composeFiles($project);

        if ($files === []) {
            return [];
        }

        $result = $this->docker->compose($project->composeProjectName(), $files, ['--profile', self::PROFILE, 'config', '--format', 'json'], $project->path, timeout: self::TIMEOUT);

        if ($result->failed()) {
            throw DockyardException::commandFailed(new Message('Compose could not read the compose file'), $result);
        }

        $model = json_decode($result->output(), true);
        $tools = [];

        foreach (is_array($model) && is_array($model['services'] ?? null) ? $model['services'] : [] as $name => $service) {
            if (is_array($service) && in_array(self::PROFILE, (array) ($service['profiles'] ?? []), true)) {
                $user = $service['user'] ?? null;
                $image = $service['image'] ?? null;
                $tools[(string) $name] = [
                    'user' => is_string($user) && $user !== '' ? $user : null,
                    'image' => is_string($image) && $image !== '' ? $image : $project->composeProjectName().'-'.$name,
                    'builds' => isset($service['build']),
                    'entrypoint' => self::words($service['entrypoint'] ?? null),
                    'command' => self::words($service['command'] ?? null),
                ];
            }
        }

        ksort($tools);

        return $tools;
    }

    /**
     * An entrypoint or command of the model as a list of words: Compose
     * gives a list, or a string for the shell form.
     *
     * @return list<string>
     */
    private static function words(mixed $value): array
    {
        if (is_string($value)) {
            return $value === '' ? [] : [$value];
        }

        return is_array($value) ? array_values(array_map(strval(...), array_filter($value, is_scalar(...)))) : [];
    }

    /**
     * What the tool runs in its container, as `compose run` decides it: the
     * service's entrypoint, then $args or, without arguments, the service's
     * command, else the image's (when the service keeps the image's
     * entrypoint, which Compose then leaves with its command). An image's
     * own entrypoint is left out: it is usually a wrapper script
     * (docker-entrypoint.sh) that says nothing of what runs.
     *
     * @param  array{image: string, entrypoint: list<string>, command: list<string>}  $tool
     * @param  list<string>  $args
     * @return list<string>
     */
    public function commandLine(array $tool, array $args): array
    {
        if ($args === [] && $tool['command'] === [] && $tool['entrypoint'] === []) {
            return $this->docker->imageCommand($tool['image']);
        }

        return [...$tool['entrypoint'], ...($args !== [] ? $args : $tool['command'])];
    }

    /**
     * What the tool's image still needs before it runs: `build` when its
     * service builds it, `pull` otherwise; null when it is here already.
     *
     * @param  array{image: string, builds: bool}  $tool
     * @return 'build'|'pull'|null
     */
    public function pendingImage(array $tool): ?string
    {
        if ($this->docker->imageExists($tool['image'])) {
            return null;
        }

        return $tool['builds'] ? 'build' : 'pull';
    }

    /**
     * Build or pull the tool's image ($step, from pendingImage()), writing
     * Compose's progress to $output.
     *
     * @param  'build'|'pull'  $step
     * @param  (callable(string): void)|null  $output
     *
     * @throws DockyardException when Compose cannot build or pull it
     */
    public function prepareImage(Project $project, string $service, string $step, ?callable $output = null): void
    {
        $result = $this->docker->compose($project->composeProjectName(), $this->compose->composeFiles($project), ['--profile', self::PROFILE, $step, $service], $project->path, $output);

        if ($result->failed()) {
            $what = $step === 'build'
                ? new Message('Could not build the image of :service', ['service' => $service])
                : new Message('Could not pull the image of :service', ['service' => $service]);

            throw DockyardException::commandFailed($what, $result);
        }
    }

    /**
     * Run the tool $service of the project with $args, attached to the
     * terminal, and return its exit code. Without a `user:` in its service,
     * it runs as $fallbackUser (this user's uid:gid). Its image is ready
     * (prepareImage()), so Compose's progress, a container created, is
     * left out.
     *
     * @param  array{user: ?string}  $tool
     * @param  list<string>  $args
     */
    public function run(Project $project, string $service, array $tool, array $args, ?string $fallbackUser, TerminalMode $terminal): int
    {
        return $this->docker->composeAttached($project->composeProjectName(), $this->compose->composeFiles($project), [
            '--progress', 'quiet',
            '--profile', self::PROFILE,
            'run', '--rm',
            ...$terminal->composeFlags(),
            ...($terminal->hasTty() ? ProjectTerminal::terminalEnv() : []),
            ...($tool['user'] === null && $fallbackUser !== null ? ['--user', $fallbackUser] : []),
            $service,
            ...$args,
        ], $project->path, $terminal);
    }
}
