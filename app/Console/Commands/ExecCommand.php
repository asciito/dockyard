<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\TerminalMode;
use App\Models\Project;

/**
 * Runs a command, or opens a shell when none is given, in a container of
 * the project in the current folder. From a subfolder it runs in the
 * matching folder of the container (see ProjectTerminal).
 */
class ExecCommand extends PassthroughCommand
{
    protected $signature = 'dockyard:exec
        {cmd?* : Command to run (a shell when omitted)}
        {--service= : Compose service (default: the web service)}
        {--user= : User to run as inside the container}
        {--no-tty : Do not attach a terminal (for pipes and scripts)}';

    protected array $sharedParameters = ['cwd'];

    protected $description = 'Run a command, or open a shell, in a container of the project in the current folder';

    protected function passthrough(Dockyard $dockyard, Project $project, TerminalMode $terminal): int
    {
        return $dockyard->exec(
            $project,
            $this->argument('cmd'),
            $this->option('service'),
            $this->workingFolder(),
            $this->option('user'),
            $terminal,
        );
    }
}
