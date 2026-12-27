<?php

namespace App\Console\Commands\Concerns;

use App\Console\LiveTail;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\InvalidComposeException;
use App\Dockyard\Runtime\MachineState;
use App\Dockyard\Runtime\RuntimeMode;
use App\Dockyard\Support\ContainerStatus;
use App\Dockyard\Support\RunState;
use Illuminate\Console\OutputStyle;
use Illuminate\Console\View\Components\Factory;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Terminal;
use Throwable;

/**
 * How a `dockyard:*` command (DockyardCommand) writes: failures as a
 * message, `--json` as JSON only with errors and warnings on stderr, states
 * in the app's colours, and slow work in a region that redraws itself.
 */
trait WritesOutput
{
    /**
     * Show why the command failed, as a message and never as a stack trace.
     * A failure Dockyard did not expect is also logged.
     */
    protected function showFailure(Throwable $e): void
    {
        if (! $e instanceof DockyardException) {
            report($e);
        }

        $this->diagnostics()->error($e->getMessage());

        if ($e instanceof InvalidComposeException && ! $e->report->exists()) {
            $this->diagnosticOutput()->writeln('<comment>Run `dockyard link` to register this folder with a generated compose file.</comment>');
        }
    }

    /**
     * Whether the user asked for JSON (`--json`), in the commands that offer it.
     */
    protected function wantsJson(): bool
    {
        return (bool) $this->optionIfDefined('json');
    }

    /**
     * Print $data as JSON, as every `--json` prints it: indented, with
     * slashes and accents as they are. It is written raw, so nothing in it
     * is read as a console tag.
     *
     * @throws \JsonException when $data cannot be encoded
     */
    protected function json(mixed $data): void
    {
        $this->output->writeln(
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            OutputInterface::OUTPUT_RAW,
        );
    }

    /**
     * The components that write errors and warnings (diagnosticOutput()).
     */
    private function diagnostics(): Factory
    {
        return new Factory($this->diagnosticOutput());
    }

    /**
     * Where errors and warnings are written: with `--json`, stderr, so the
     * output stays JSON that a script can read; otherwise the output.
     */
    private function diagnosticOutput(): OutputStyle
    {
        $output = $this->output->getOutput();

        if (! $this->wantsJson() || ! $output instanceof ConsoleOutputInterface) {
            return $this->output;
        }

        return new OutputStyle($this->input, $output->getErrorOutput());
    }

    /**
     * A state in the colour the app gives it (the state map of the design
     * system): running green; partial, and a container restarting or
     * paused, yellow; a missing machine and a dead container red; anything
     * else (stopped, unknown, exited, created, a missing container) grey.
     * $state is a project's or add-on's, the machine's, or a container's as
     * Docker gives it. Only a terminal shows the colour; pipes and NO_COLOR
     * get the plain word.
     */
    protected function coloredState(RunState|MachineState|string $state): string
    {
        $value = is_string($state) ? $state : $state->value;

        $color = match (true) {
            $value === 'running' => 'green',
            in_array($value, ['partial', 'restarting', 'paused'], true) => 'yellow',
            $state === MachineState::Missing, $value === 'dead' => 'red',
            default => 'gray',
        };

        return "<fg={$color}>{$value}</>";
    }

    /**
     * The state of a project or add-on, with how many services keep
     * restarting and how many the user stopped by hand:
     * "partial (1 restarting, 1 stopped by you)".
     */
    protected function describedState(ContainerStatus $status): string
    {
        $stopped = $status->stoppedByUserCount();

        $notes = array_filter([
            $status->restarting > 0 ? "{$status->restarting} restarting" : null,
            $stopped > 0 ? "{$stopped} stopped by you" : null,
        ]);

        return $this->coloredState($status->state).($notes === [] ? '' : ' ('.implode(', ', $notes).')');
    }

    /**
     * The runtime mode as `doctor` and `runtime status` show it.
     */
    protected function describedMode(RuntimeMode $mode): string
    {
        return $mode === RuntimeMode::Managed ? 'managed (the Dockyard machine)' : 'external (your own Docker)';
    }

    /**
     * Run $work, a slow domain call that writes its output as it goes to the
     * callable it receives, and return what it returns.
     *
     * In a terminal the output is a region that redraws itself ($status and
     * the last lines, LiveTail) and folds to one line (✓ $status) when $work
     * ends, before the command's own result; if $work fails, everything it
     * wrote is printed before the error. Anywhere else (a pipe, NO_COLOR, `-v`, or an
     * operation the app spawned, whose output is its log) each line is
     * written as it comes.
     *
     * @template TResult
     *
     * @param  string  $status  what is happening, such as "Starting shop"
     * @param  callable(callable(string): void): TResult  $work
     * @return TResult
     */
    protected function streaming(string $status, callable $work): mixed
    {
        $tail = $this->liveTail($status);

        if ($tail === null) {
            return $work(fn (string $chunk) => $this->output->write($chunk));
        }

        try {
            $result = $work($tail);
        } catch (Throwable $e) {
            $this->output->write($tail->fail(), false, OutputInterface::OUTPUT_RAW);

            throw $e;
        }

        $tail->finish();

        return $result;
    }

    /**
     * A live region for $status, or null when the output is not a terminal
     * that can redraw it, or the user asked to see every line (`-v`).
     */
    private function liveTail(string $status): ?LiveTail
    {
        $output = $this->output->getOutput();

        if ($this->launchedByTheApp() || ! $output instanceof ConsoleOutputInterface || ! $output->isDecorated() || $output->isVerbose()) {
            return null;
        }

        return new LiveTail($output->section(), $status, (new Terminal)->getWidth());
    }

    /**
     * Whether the app spawned the command (HoldsOperations::launchedByTheApp()).
     */
    abstract protected function launchedByTheApp(): bool;

    /**
     * The option $name, or null (DockyardCommand::optionIfDefined()).
     */
    abstract private function optionIfDefined(string $name): mixed;
}
