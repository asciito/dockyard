<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Compose\ComposeOverride;
use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Docker\Docker;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\FolderPath;
use App\Dockyard\Support\TerminalMode;
use App\Models\Project;

/**
 * Runs commands in the containers of a registered project, attached to the
 * user's terminal: a shell, `php artisan` or any `docker compose` subcommand.
 */
final class ProjectTerminal
{
    /**
     * Opens bash, or sh, with Dockyard's shell profile when the container has
     * it. Not a login shell: Debian's /etc/profile resets the image's PATH.
     */
    private const SHELL_LAUNCHER = 'rc='.ComposeOverride::SHELL_PROFILE."\n".<<<'SH'
        if command -v bash >/dev/null 2>&1; then
          [ -r "$rc" ] && exec bash --rcfile "$rc"
          exec bash
        fi
        [ -r "$rc" ] && export ENV="$rc"
        exec sh
        SH;

    public function __construct(
        private readonly ProjectCompose $compose,
        private readonly Docker $docker,
    ) {}

    /**
     * Run $command (a shell when empty) in a running container of a
     * registered project, attached to the terminal. From a subfolder of the
     * project, the command runs in the matching folder of the container
     * when the project is bind-mounted; $workdir, a folder of the container,
     * wins over it. $env are `KEY=value` variables for the command. Returns
     * the command's exit code.
     *
     * @param  list<string>  $command
     * @param  list<string>  $env
     */
    public function exec(Project $project, array $command, ?string $service = null, ?string $cwd = null, ?string $user = null, TerminalMode $terminal = TerminalMode::Attached, array $env = [], ?string $workdir = null): int
    {
        $report = $this->compose->inspect($project);

        if (! $report->exists()) {
            throw new DockyardException(':name has no compose file.', ['name' => $project->name]);
        }

        $service = $service !== null && $service !== '' ? $service : ($project->webService->name ?? $report->suggestedService);

        if ($service === null || ! in_array($service, $report->serviceNames(), true)) {
            throw new DockyardException('There is no [:service] service in the compose file of :name. Available: :services.', ['service' => $service, 'name' => $project->name, 'services' => implode(', ', $report->serviceNames())]);
        }

        if (! in_array($service, $this->docker->runningServices($project->composeProjectName()), true)) {
            throw new DockyardException('The [:service] container of :name is not running. Start it with `dockyard up`.', ['service' => $service, 'name' => $project->name]);
        }

        if ($workdir === null || $workdir === '') {
            $workdir = $cwd !== null ? $this->containerPath($project, $report, $service, $cwd) : null;
        }

        $args = [
            'exec',
            ...$terminal->composeExecFlags(),
            ...($terminal->hasTty() ? self::terminalEnv() : []),
            ...array_merge(...array_map(fn (string $variable) => ['--env', $variable], $env)),
            ...($user !== null && $user !== '' ? ['--user', $user] : []),
            ...($workdir !== null ? ['--workdir', $workdir] : []),
            $service,
            ...($command ?: ['sh', '-c', self::SHELL_LAUNCHER]),
        ];

        $files = $this->compose->composeFiles($project);

        return $this->docker->composeAttached($project->composeProjectName(), $files, $args, $project->path, $terminal);
    }

    /**
     * Run `php artisan` in a container of a Laravel project, in the folder the
     * project is mounted at, from any subfolder of it.
     *
     * @param  list<string>  $args
     */
    public function artisan(Project $project, array $args, ?string $service = null, ?string $user = null, TerminalMode $terminal = TerminalMode::Attached): int
    {
        if (! $this->compose->isLaravel($project)) {
            throw new DockyardException(':name is not a Laravel project: there is no artisan file in its folder.', ['name' => $project->name]);
        }

        return $this->exec($project, ['php', 'artisan', ...$args], $service, $project->path, $user, $terminal);
    }

    /**
     * Run any `docker compose` subcommand (ps, logs, restart, run…) on a
     * registered project, with its compose file and Dockyard's override.
     *
     * @param  list<string>  $args
     */
    public function composeCommand(Project $project, array $args, TerminalMode $terminal = TerminalMode::Attached): int
    {
        $files = $this->compose->composeFiles($project);

        if ($files === []) {
            throw new DockyardException(':name has no compose file.', ['name' => $project->name]);
        }

        return $this->docker->composeAttached($project->composeProjectName(), $files, $args ?: ['ps'], $project->path, $terminal);
    }

    /**
     * Where $cwd (a folder of the project) is inside the container, through
     * the deepest bind mount that contains it; null when none does.
     */
    private function containerPath(Project $project, ComposeReport $report, string $service, string $cwd): ?string
    {
        $cwd = FolderPath::normalize($cwd);
        $deepest = null;

        foreach ($report->bindMounts($service, $project->path) as $mount) {
            if ($mount->contains($cwd) && strlen($mount->source) > strlen($deepest->source ?? '')) {
                $deepest = $mount;
            }
        }

        return $deepest?->containerPath($cwd);
    }

    /**
     * Colors for a pseudo-terminal, as `--env` flags of `docker exec` and
     * `docker run`. Images rarely know the host's own terminal (e.g.
     * xterm-ghostty), but all of them know xterm-256color.
     *
     * @return list<string>
     */
    public static function terminalEnv(): array
    {
        $term = (string) getenv('TERM');
        $colorTerm = (string) getenv('COLORTERM');

        return [
            ...($term !== '' && $term !== 'dumb' ? ['--env', 'TERM=xterm-256color'] : []),
            ...($colorTerm !== '' ? ['--env', "COLORTERM={$colorTerm}"] : []),
        ];
    }
}
