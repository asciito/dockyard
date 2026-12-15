<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Tools\Tool;
use Throwable;

/**
 * Runs a utility tool (composer, node, npm, npx) in a container that is
 * removed when it ends, in the current folder, registered or not (see
 * ToolRunner), and ends with the tool's exit code. Takes no lock: like
 * exec, it is a process in the foreground. The CLI's `composer`, `node`,
 * `npm` and `npx` are shortcuts to it.
 */
class ToolCommand extends DockyardCommand
{
    protected $signature = 'dockyard:tool
        {tool : The tool: composer, node, npm or npx}
        {args?* : Arguments for the tool}';

    protected array $sharedParameters = ['cwd'];

    protected $description = 'Run composer, node, npm or npx in a container removed when it ends, in the current folder';

    public function handle(Dockyard $dockyard): int
    {
        try {
            $tool = Tool::tryFrom((string) $this->argument('tool'))
                ?? throw new DockyardException('There is no [:tool] tool. Available: :tools.', ['tool' => $this->argument('tool'), 'tools' => Tool::names()]);

            return $dockyard->tool($tool, $this->argument('args'), (string) $this->workingFolder(), $this->terminalMode());
        } catch (Throwable $e) {
            $this->showFailure($e);

            return self::FAILURE;
        }
    }
}
