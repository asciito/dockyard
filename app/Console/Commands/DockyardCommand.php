<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\HoldsOperations;
use App\Console\Commands\Concerns\ResolvesProjects;
use App\Console\Commands\Concerns\WritesOutput;
use App\Console\Summary;
use App\Dockyard\Database\DockyardDatabase;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Stubs;
use App\Dockyard\Support\TerminalMode;
use App\Dockyard\Support\Warnings;
use App\Models\Addon;
use App\Models\Project;
use Illuminate\Console\Command;
use PDOException;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * The base of every `dockyard:*` command. It takes the operation's lock when
 * the app spawned the command, brings the registry up to date, finds the
 * project or add-on the command acts on and turns failures into a message.
 * A command receives what it uses as parameters of handle(); this class
 * resolves only what its own steps need.
 *
 * This class declares and reads the shared parameters and runs the steps
 * (execute(), perform(), and changeHeld() for the slow action over a project
 * or an add-on); its concerns hold the locks (HoldsOperations),
 * find what the command acts on (ResolvesProjects) and write the output
 * (WritesOutput).
 */
abstract class DockyardCommand extends Command
{
    use HoldsOperations;
    use ResolvesProjects;
    use WritesOutput;

    /**
     * The parameters many commands share, declared here once and added
     * after the command's own signature: `{slug?}` (the project, else the
     * one in the working folder), or `slugs` for the commands that take
     * several (`{slug?*}`), `--cwd=` (the folder the `dockyard` script ran
     * in) and `--operation=` (the app's operation).
     *
     * @var list<'slug'|'slugs'|'cwd'|'operation'>
     */
    protected array $sharedParameters = [];

    public function __construct()
    {
        parent::__construct();

        $definition = $this->getDefinition();

        if (in_array('slug', $this->sharedParameters, true)) {
            $definition->addArgument(new InputArgument('slug', InputArgument::OPTIONAL, 'Project slug (defaults to the project in the current folder)'));
        }

        if (in_array('slugs', $this->sharedParameters, true)) {
            $definition->addArgument(new InputArgument('slug', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Project slugs (default to the project in the current folder)'));
        }

        if (in_array('cwd', $this->sharedParameters, true)) {
            $definition->addOption(new InputOption('cwd', null, InputOption::VALUE_OPTIONAL, 'Internal: the folder the dockyard command ran in'));
        }

        if (in_array('operation', $this->sharedParameters, true)) {
            $definition->addOption(new InputOption('operation', null, InputOption::VALUE_OPTIONAL, 'Internal: report progress to the app'));
        }
    }

    /**
     * Run the command holding its operation's lock, when the app spawned it
     * for one, and with the registry ready.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $lock = $this->claimOperation();

        if ($lock === false) {
            $this->diagnostics()->error(Operations::busy()->english());

            return self::FAILURE;
        }

        try {
            rescue(fn () => $this->laravel->make(Stubs::class)->publish());

            return $this->executeWithRegistry($input, $output);
        } finally {
            $lock?->release();
            $this->releaseHeldLocks();
        }
    }

    /**
     * Bring the registry database up to date before the command runs: the
     * CLI may run before the app ever did, or after an update. A
     * database that cannot be read stops the command and sends the user to
     * the app, which offers the way out; a command that works without the
     * registry (needsRegistry()) runs anyway.
     */
    private function executeWithRegistry(InputInterface $input, OutputInterface $output): int
    {
        $failure = $this->prepareRegistry();

        if ($failure !== null && $this->needsRegistry()) {
            $this->diagnostics()->error($failure->english());
            $this->finishOperation(false, $failure);

            return self::FAILURE;
        }

        return parent::execute($input, $output);
    }

    /**
     * Whether the command cannot run without the registry database. The
     * supervisor and the teardown run anyway: the app has to be able to
     * quit, and the router to stop, whatever happened to the database.
     */
    protected function needsRegistry(): bool
    {
        return true;
    }

    /**
     * Why the registry database cannot be used, or null once it is up to date:
     * also when SQLite refuses to update it, for example while another
     * process keeps it locked.
     */
    private function prepareRegistry(): ?Message
    {
        $database = $this->laravel->make(DockyardDatabase::class);
        $problem = $database->problem();

        if ($problem !== null) {
            return $database->unreadable($problem)->reason;
        }

        try {
            $database->ensureMigrated();
        } catch (DockyardException $e) {
            return $e->reason;
        } catch (PDOException $e) {
            return DockyardException::commandFailed('Could not update the Dockyard database', DockyardDatabase::reason($e))->reason;
        }

        return null;
    }

    /**
     * Whether there is someone to ask: the command may ask (no
     * `--no-interaction`) and its input is a terminal. With the input
     * piped, Laravel Prompts answers every question with its default
     * without showing it.
     */
    protected function hasTerminal(): bool
    {
        return $this->input->isInteractive() && $this->laravel->make(Host::class)->stdinIsTerminal();
    }

    /**
     * How the command talks to the terminal, from docker's flags when the
     * command has them: `-i` (`--interactive`), `-t` (`--tty`) and `-d`
     * (`--detach`). With none of them, Attached when the CLI runs in a
     * terminal and Piped in a pipe or a script.
     */
    protected function terminalMode(): TerminalMode
    {
        $interactive = (bool) $this->optionIfDefined('interactive');
        $tty = (bool) $this->optionIfDefined('tty');

        if ($this->optionIfDefined('detach')) {
            if ($interactive || $tty) {
                throw new DockyardException('-d cannot be combined with -i or -t: a command in the background has no terminal.');
            }

            return TerminalMode::Detached;
        }

        if ($interactive && $tty && ! stream_isatty(STDIN)) {
            throw new DockyardException('The input is not a terminal: drop -t to read it from a pipe.');
        }

        return match (true) {
            $interactive && $tty => TerminalMode::Attached,
            $interactive => TerminalMode::Piped,
            $tty => TerminalMode::TtyOnly,
            default => stream_isatty(STDIN) && stream_isatty(STDOUT) ? TerminalMode::Attached : TerminalMode::Piped,
        };
    }

    /**
     * Run $callback and translate failures into a clean message. What it
     * returns is its summary: a Summary is printed as the command's last
     * line, a string or a Message is not (the command told its result in
     * its own words), and with nothing returned the summary is $label.
     * Warnings the domain left along the way are shown after it. When the
     * command was spawned by the app (`--operation=`), report the outcome
     * to the operation state file as well.
     *
     * @param  callable(): (Summary|Message|string|null|void)  $callback
     */
    protected function perform(string $label, callable $callback): int
    {
        $operation = $this->operationOption();

        if ($operation !== null && OperationKey::tryParse($operation) === null) {
            $this->diagnostics()->error("[{$operation}] is not a valid operation key.");

            return self::FAILURE;
        }

        try {
            $result = $callback();

            if ($result instanceof Summary) {
                $this->components->info($result->message()->english().'.');
            }

            $warnings = $this->laravel->make(Warnings::class)->pull();

            foreach ($warnings as $warning) {
                $this->diagnostics()->warn($warning->english());
            }

            // The result of a success is for the CLI and the log; the interface tells its own.
            $this->finishOperation(true, $this->summaryOf($result, $label), $warnings);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->showFailure($e);
            // They belong to what failed, not to the next target of the command.
            $this->laravel->make(Warnings::class)->pull();
            // What Dockyard did not expect is told in its own words; the error itself is in the log.
            $this->finishOperation(false, $e instanceof DockyardException ? $e->reason : new Message('Dockyard ran into an unexpected problem', detail: $e->getMessage()));

            return self::FAILURE;
        }
    }

    /**
     * Run $work once for each target, in order, as perform() runs it, and
     * return the worst exit code: a failure does not stop the rest. The
     * locks one target takes are released before the next one, and with
     * several, each result goes under the name of its target. The app
     * follows one operation, so with `--operation=` there can only be one.
     *
     * @template TTarget of string|null
     *
     * @param  non-empty-list<TTarget>  $targets
     * @param  callable(TTarget): (Summary|Message|string|null|void)  $work
     */
    private function performOnEach(string $label, array $targets, callable $work): int
    {
        $several = count($targets) > 1;

        if ($several && $this->launchedByTheApp()) {
            return $this->perform($label, fn () => throw new DockyardException('--operation works on exactly one target, and :count were given.', ['count' => count($targets)]));
        }

        $exitCode = self::SUCCESS;

        foreach ($targets as $target) {
            if ($several) {
                $this->line('  <options=bold>'.OutputFormatter::escape((string) $target).'</>');
            }

            $exitCode = max($exitCode, $this->perform($label, fn () => $work($target)));
            $this->releaseHeldLocks();
        }

        return $exitCode;
    }

    /**
     * Run a slow action over each project the command changes, the ones
     * given as `{slug?*}` or the one in the working folder, as
     * performOnEach() runs it: each project is held while $work changes it
     * (changeHeld()).
     *
     * @param  string  $status  what is happening, with `:name` for the project's name: "Starting :name"
     * @param  callable(Project, callable(string): void): Project  $work
     * @param  callable(Project): (Summary|Message|string)  $result
     */
    protected function performOnProject(string $label, string $status, callable $work, callable $result): int
    {
        return $this->performOnEach(
            $label,
            $this->slugs() ?: [null],
            fn (?string $slug) => $this->changeHeld(fn () => $this->holdProject($slug), $status, $work, $result),
        );
    }

    /**
     * The slow action of a command over one project or add-on, the work
     * perform() runs: take it held ($held: holdProject(), or the add-on's
     * own), run $work over it as streaming() shows it, and return what
     * $result tells of it as $work left it, which is the summary of
     * perform(). It names its target only through $held, so a command that
     * acts on several runs it once for each.
     *
     * @template TTarget of Project|Addon
     * @template TResult of Summary|Message|string
     *
     * @param  callable(): TTarget  $held
     * @param  string  $status  what is happening, with `:name` for the target's name: "Starting :name"
     * @param  callable(TTarget, callable(string): void): TTarget  $work
     * @param  callable(TTarget): TResult  $result
     * @return TResult
     */
    protected function changeHeld(callable $held, string $status, callable $work, callable $result): Summary|Message|string
    {
        $target = $held();
        $changed = $this->streaming(strtr($status, [':name' => $target->name]), fn (callable $output) => $work($target, $output));

        return $result($changed);
    }

    /**
     * The summary of a success: what the work returned, else $label.
     */
    private function summaryOf(mixed $result, string $label): Message
    {
        return match (true) {
            $result instanceof Summary => $result->message(),
            $result instanceof Message => $result,
            is_string($result) => Message::raw($result),
            default => Message::raw($label),
        };
    }

    /**
     * Run the action the `action` argument names, as perform() runs it:
     * $actions gives the label and the work of each action, by name, and
     * `list|ls` answers to both. An action that takes several targets gives
     * them too, and its work runs once for each (performOnEach()). An
     * unknown action fails with the names it knows, the aliases left out.
     *
     * @param  array<string, array{string, callable(): mixed}|array{string, callable(string): mixed, non-empty-list<string>}>  $actions
     */
    protected function dispatchAction(array $actions): int
    {
        $action = (string) $this->argumentIfDefined('action');

        foreach ($actions as $names => $definition) {
            if (! in_array($action, explode('|', $names), true)) {
                continue;
            }

            return isset($definition[2])
                ? $this->performOnEach($definition[0], $definition[2], $definition[1])
                : $this->perform($definition[0], $definition[1]);
        }

        $known = array_map(fn (string $names) => explode('|', $names)[0], array_keys($actions));
        $last = array_pop($known);
        $names = $known === [] ? (string) $last : new Message(':actions or :last', ['actions' => implode(', ', $known), 'last' => (string) $last]);

        return $this->perform('Unknown action', fn () => throw new DockyardException('Unknown action. Use :actions.', ['actions' => $names]));
    }

    /**
     * The option $name of the commands whose signature has it, or null. The
     * steps of this base class serve every command, each with its own
     * signature, so they never assume one.
     */
    private function optionIfDefined(string $name): mixed
    {
        return $this->hasOption($name) ? $this->input->getOption($name) : null;
    }

    /**
     * Like optionIfDefined(), for an argument.
     */
    private function argumentIfDefined(string $name): mixed
    {
        return $this->hasArgument($name) ? $this->input->getArgument($name) : null;
    }
}
