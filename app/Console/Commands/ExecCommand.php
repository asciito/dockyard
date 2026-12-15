<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\TerminalMode;
use App\Models\Project;

/**
 * Runs a command, or opens a shell when none is given, in a container of
 * the project in the current folder. From a subfolder it runs in the
 * matching folder of the container (see ProjectTerminal), unless --workdir
 * names another. Takes docker's -i, -t, -d, -e and -w.
 */
class ExecCommand extends PassthroughCommand
{
    protected $signature = 'dockyard:exec
        {cmd?* : Command to run (a shell when omitted)}
        {--service= : Compose service (default: the web service)}
        {--user= : User to run as inside the container}
        {--i|interactive : Keep the standard input open, as docker exec -i}
        {--t|tty : Allocate a pseudo-terminal, as docker exec -t (with neither -i nor -t, it depends on whether this runs in a terminal)}
        {--d|detach : Run the command in the background, as docker exec -d}
        {--e|container-env=* : A KEY=value variable for the command (-e and --env of the dockyard command)}
        {--w|workdir= : Folder inside the container to run in (default: the one matching the current folder)}';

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
            $this->option('container-env'),
            $this->option('workdir'),
        );
    }
}
