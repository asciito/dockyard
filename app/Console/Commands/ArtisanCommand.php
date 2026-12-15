<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\TerminalMode;
use App\Models\Project;

/**
 * `php artisan` in the web container of the Laravel project in the current
 * folder, always from the project's root inside the container. Fails when the
 * folder has no `artisan` file.
 */
class ArtisanCommand extends PassthroughCommand
{
    protected $signature = 'dockyard:artisan
        {args?* : Arguments for artisan (the command list when omitted)}
        {--service= : Compose service (default: the web service)}
        {--user= : User to run as inside the container}
        {--i|interactive : Keep the standard input open, as docker exec -i}
        {--t|tty : Allocate a pseudo-terminal, as docker exec -t (with neither -i nor -t, it depends on whether this runs in a terminal)}';

    protected array $sharedParameters = ['cwd'];

    protected $description = 'Run php artisan in a container of the Laravel project in the current folder';

    protected function passthrough(Dockyard $dockyard, Project $project, TerminalMode $terminal): int
    {
        return $dockyard->artisan($project, $this->argument('args'), $this->option('service'), $this->option('user'), $terminal);
    }
}
