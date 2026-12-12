<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\TerminalMode;
use App\Models\Project;

/**
 * Any `docker compose` subcommand (`ps` when none is given) on the project in
 * the current folder, with the same `-f` files as `up`, Dockyard's override
 * included. The CLI's `ps` and `logs` are shortcuts to it.
 */
class ComposeCommand extends PassthroughCommand
{
    protected $signature = 'dockyard:compose
        {args?* : docker compose arguments (default: ps)}
        {--no-tty : Do not attach a terminal (for pipes and scripts)}';

    protected array $sharedParameters = ['cwd'];

    protected $description = 'Run docker compose on the project in the current folder, with Dockyard\'s override';

    protected function passthrough(Dockyard $dockyard, Project $project, TerminalMode $terminal): int
    {
        return $dockyard->composeCommand($project, $this->argument('args'), $terminal);
    }
}
