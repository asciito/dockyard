<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\Warnings;
use Closure;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * Runs a utility tool in a container that is removed when it ends, in the
 * current folder, registered or not (see ToolRunner), and ends with the
 * tool's exit code: one the project defines (a Compose service with the
 * profile `tools`) or one of the catalog (composer, node, npm, npx). The
 * project's wins. Without a tool, lists them. Takes no lock: like exec, it
 * is a process in the foreground. The CLI's `composer`, `node`, `npm` and
 * `npx` are shortcuts to it.
 */
class ToolCommand extends DockyardCommand
{
    protected $signature = 'dockyard:tool
        {tool? : The tool: composer, node, npm, npx or one the project defines (the list when omitted)}
        {args?* : Arguments for the tool}';

    protected array $sharedParameters = ['cwd'];

    protected $description = 'Run a tool in a container removed when it ends, in the current folder: composer, node, npm, npx or the project\'s own';

    public function handle(Dockyard $dockyard): int
    {
        try {
            $name = $this->argument('tool');

            if ($name === null || $name === '') {
                $this->list($dockyard->availableTools((string) $this->workingFolder()));

                return self::SUCCESS;
            }

            $exitCode = $dockyard->tool((string) $name, $this->argument('args'), (string) $this->workingFolder(), $this->terminalMode(), $this->announce(...), $this->prepare(...));
            $this->showWarnings();

            return $exitCode;
        } catch (Throwable $e) {
            $this->showWarnings();
            $this->showFailure($e);

            return self::FAILURE;
        }
    }

    /**
     * Pulling or building the tool's image, in the region `up` uses: the
     * last lines while it works, folded to one line when it is done.
     *
     * @param  Closure(callable(string): void): void  $work
     */
    private function prepare(string $status, Closure $work): void
    {
        $this->streaming($status, $work);
    }

    /**
     * One line before the tool's own output, on stderr and only in a
     * terminal, so pipes and scripts get the tool's output alone:
     * `TOOL  composer install  (serversideup/php:8.4.28-cli-alpine)`.
     */
    private function announce(string $command, string $where): void
    {
        if (! stream_isatty(STDERR)) {
            return;
        }

        $this->output->getErrorStyle()->writeln(sprintf(
            '  <fg=black;bg=cyan;options=bold> TOOL </> <options=bold>%s</>  <fg=gray>(%s)</>',
            OutputFormatter::escape($command),
            OutputFormatter::escape($where),
        ));
    }

    /**
     * @param  array{catalog: list<string>, project: list<string>}  $tools
     */
    private function list(array $tools): void
    {
        $this->showWarnings();

        foreach ($tools['project'] as $name) {
            $this->components->twoColumnDetail($name, __('this project'));
        }

        foreach (array_diff($tools['catalog'], $tools['project']) as $name) {
            $this->components->twoColumnDetail($name, 'Dockyard');
        }
    }

    /**
     * The warnings the domain left, such as a project whose tools could not
     * be read, on stderr: the tool's own output stays clean.
     */
    private function showWarnings(): void
    {
        foreach ($this->laravel->make(Warnings::class)->pull() as $warning) {
            $this->output->getErrorStyle()->writeln('  <fg=black;bg=yellow;options=bold> WARN </> '.$warning->english());
        }
    }
}
