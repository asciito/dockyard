<?php

namespace App\Dockyard\Concerns;

use App\Dockyard\Support\TerminalMode;
use App\Models\Project;
use Closure;

/**
 * Dockyard's API for commands and logs in a project's containers. Only
 * Dockyard uses it: it calls Dockyard's collaborators.
 */
trait RunsContainerCommands
{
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
        return $this->terminal->exec($project, $command, $service, $cwd, $user, $terminal, $env, $workdir);
    }

    /**
     * Run `php artisan` in a container of a Laravel project, in the folder the
     * project is mounted at, from any subfolder of it.
     *
     * @param  list<string>  $args
     */
    public function artisan(Project $project, array $args, ?string $service = null, ?string $user = null, TerminalMode $terminal = TerminalMode::Attached): int
    {
        return $this->terminal->artisan($project, $args, $service, $user, $terminal);
    }

    /**
     * Run any `docker compose` subcommand (ps, logs, restart, run…) on a
     * registered project, with its compose file and Dockyard's override.
     *
     * @param  list<string>  $args
     */
    public function composeCommand(Project $project, array $args, TerminalMode $terminal = TerminalMode::Attached): int
    {
        return $this->terminal->composeCommand($project, $args, $terminal);
    }

    /**
     * Run the utility tool $name in a container removed when it ends: the
     * project's own tool of that name when $cwd is in a project that
     * defines one, else the catalog's (composer, node, npm, npx), with the
     * folder mounted, registered or not. An image that is not here yet is
     * pulled or built first, through $preparing; just before the tool
     * starts, $starting receives what runs in the container and where.
     * Returns the tool's exit code.
     *
     * @param  list<string>  $args
     * @param  (Closure(string $command, string $where): void)|null  $starting
     * @param  (Closure(string $status, Closure(callable(string): void): void $work): void)|null  $preparing
     */
    public function tool(string $name, array $args, string $cwd, TerminalMode $terminal = TerminalMode::Attached, ?Closure $starting = null, ?Closure $preparing = null): int
    {
        return $this->tools->run($name, $args, $cwd, $terminal, $starting, $preparing);
    }

    /**
     * The tools that can run in the folder $cwd: the catalog's and those of
     * the project it is in.
     *
     * @return array{catalog: list<string>, project: list<string>}
     */
    public function availableTools(string $cwd): array
    {
        return $this->tools->available($cwd);
    }

    /**
     * The last $lines lines the project's containers logged.
     */
    public function logs(Project $project, int $lines = 300): string
    {
        return $this->runner->logs($project, $lines);
    }
}
