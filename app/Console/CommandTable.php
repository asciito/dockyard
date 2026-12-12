<?php

namespace App\Console;

use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * A table of `dockyard:*` commands in the docs (docs/manual/cli.md and
 * docs/arquitectura/cli.md), rebuilt from the real signatures. The first
 * column (the command, its arguments and options) is generated, in artisan
 * form (`dockyard:up`) or as typed in a terminal (`dockyard up`); the second
 * is written by hand and kept row by row. A command without a row gets one
 * with its own description, to be rewritten; a row whose command is not in
 * the table any more is dropped.
 */
final class CommandTable
{
    public const START = '<!-- commands:start -->';

    public const END = '<!-- commands:end -->';

    /** Options the app and the script pass; the table names them below it. */
    private const INTERNAL_OPTIONS = ['cwd', 'operation'];

    /**
     * @param  array<string, Command>  $commands  The `dockyard:*` commands, by name.
     * @param  string  $header  The header row: `| Comando | Qué hace |`.
     * @param  bool  $asTyped  Whether to show `dockyard up` instead of `dockyard:up`.
     */
    public function __construct(
        private readonly array $commands,
        private readonly string $header = '| Comando | Qué hace |',
        private readonly bool $asTyped = false,
    ) {}

    /**
     * The markdown with the table between the markers rebuilt; the rest is
     * left as it is.
     */
    public function update(string $markdown): string
    {
        $start = strpos($markdown, self::START);
        $end = strpos($markdown, self::END);

        if ($start === false || $end === false || $end < $start) {
            throw new RuntimeException('The command table markers ('.self::START.' and '.self::END.') are missing.');
        }

        $tableStart = $start + strlen(self::START);
        $current = substr($markdown, $tableStart, $end - $tableStart);

        return substr($markdown, 0, $tableStart)."\n".$this->render($this->descriptions($current))."\n".substr($markdown, $end);
    }

    /**
     * The command as the table shows it: `dockyard:up {slug?} --force`, or
     * `dockyard up {slug?} --force` as typed.
     */
    public function synopsis(Command $command): string
    {
        $definition = $command->getDefinition();

        $arguments = array_map(fn (InputArgument $argument) => $this->argument($argument), $definition->getArguments());

        $options = array_map(
            fn (InputOption $option) => $this->option($option),
            array_filter($definition->getOptions(), fn (InputOption $option) => ! in_array($option->getName(), self::INTERNAL_OPTIONS, true)),
        );

        $name = (string) $command->getName();

        if ($this->asTyped) {
            $name = str_replace('dockyard:', 'dockyard ', $name);
        }

        return implode(' ', [$name, ...array_values($arguments), ...array_values($options)]);
    }

    /**
     * @param  array<string, string>  $descriptions  What each command does, by command name, in table order.
     */
    private function render(array $descriptions): string
    {
        $known = array_intersect_key($descriptions, $this->commands);
        $added = array_diff_key($this->commands, $descriptions);

        $rows = [];

        foreach ($known as $name => $description) {
            $rows[] = $this->row($this->commands[$name], $description);
        }

        foreach ($added as $command) {
            $rows[] = $this->row($command, $command->getDescription());
        }

        return $this->header."\n|---|---|\n".implode("\n", $rows);
    }

    private function row(Command $command, string $description): string
    {
        return '| `'.$this->synopsis($command).'` | '.$description.' |';
    }

    /**
     * What each row already in the table says its command does, by command
     * name in artisan form, whichever form the row shows.
     *
     * @return array<string, string>
     */
    private function descriptions(string $table): array
    {
        preg_match_all('/^\| `dockyard[: ]([\w-]+)[^`]*` \| (.*) \|$/m', $table, $matches, PREG_SET_ORDER);

        $descriptions = [];

        foreach ($matches as [, $name, $description]) {
            $descriptions['dockyard:'.$name] = $description;
        }

        return $descriptions;
    }

    private function argument(InputArgument $argument): string
    {
        $default = $argument->getDefault();

        return '{'.$argument->getName().match (true) {
            $argument->isArray() => '?*',
            is_string($default) => '='.$default,
            ! $argument->isRequired() => '?',
            default => '',
        }.'}';
    }

    private function option(InputOption $option): string
    {
        if (! $option->acceptValue()) {
            return '--'.$option->getName();
        }

        $default = $option->getDefault();

        return '--'.$option->getName().'='.(is_scalar($default) ? $default : '');
    }
}
