<?php

namespace App\Console\Commands;

use App\Dockyard\Cli\CliScript;
use App\Dockyard\Host\Host;
use App\Dockyard\Support\Paths;

/**
 * Writes the `dockyard` script (CliScript) to the PATH, asking macOS for an
 * administrator password when the folder is not writable. --print shows the
 * script without installing it.
 */
class InstallCliCommand extends DockyardCommand
{
    protected $signature = 'dockyard:install-cli
        {--path= : Where to install it (default: /usr/local/bin/dockyard)}
        {--print : Print the script instead of installing it}';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Install the `dockyard` command in your PATH';

    public function handle(Host $host, Paths $paths): int
    {
        $script = CliScript::forThisApp($paths->home());

        if ($this->option('print')) {
            $this->output->write($script);

            return self::SUCCESS;
        }

        $target = $this->option('path') ?: config('dockyard.cli_path');

        return $this->perform('CLI installed', function () use ($host, $target, $script) {
            $host->installCli($target, $script);
            $this->components->info("Installed {$target}. Run `dockyard link` inside a project folder.");
        });
    }
}
