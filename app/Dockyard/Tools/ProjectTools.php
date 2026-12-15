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
     * The project's tools, by service name, with the user each one runs as
     * when its service sets one.
     *
     * @return array<string, array{user: ?string}>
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
                $tools[(string) $name] = ['user' => is_string($user) && $user !== '' ? $user : null];
            }
        }

        ksort($tools);

        return $tools;
    }

    /**
     * Run the tool $service of the project with $args, attached to the
     * terminal, and return its exit code. Without a `user:` in its service,
     * it runs as $fallbackUser (this user's uid:gid).
     *
     * @param  array{user: ?string}  $tool
     * @param  list<string>  $args
     */
    public function run(Project $project, string $service, array $tool, array $args, ?string $fallbackUser, TerminalMode $terminal): int
    {
        return $this->docker->composeAttached($project->composeProjectName(), $this->compose->composeFiles($project), [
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
