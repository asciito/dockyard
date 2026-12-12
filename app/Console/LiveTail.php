<?php

namespace App\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\ConsoleSectionOutput;

/**
 * The output of a slow step (Docker, Caddy, Playwright) as a region of the
 * terminal that redraws itself: what is happening and its last lines, like
 * `docker compose up` does. When the step ends it folds to one line that
 * stays, so every step leaves its trace. It keeps everything it received,
 * so a failure can show it whole. Only for a terminal: see
 * DockyardCommand::streaming().
 */
final class LiveTail
{
    /** How many of the last lines stay on screen. */
    private const VISIBLE_LINES = 5;

    /**
     * Every complete line received.
     *
     * @var list<string>
     */
    private array $lines = [];

    /** The start of a line whose end has not arrived yet. */
    private string $partial = '';

    /**
     * @param  string  $status  what is happening, such as "Starting shop"
     * @param  int  $width  the terminal's width: a line that wrapped would leave its rest behind on every redraw
     */
    public function __construct(
        private readonly ConsoleSectionOutput $section,
        private readonly string $status,
        private readonly int $width,
    ) {
        $this->render();
    }

    /**
     * Take a chunk of output, which may hold several lines or part of one.
     */
    public function __invoke(string $chunk): void
    {
        $parts = explode("\n", $this->partial.str_replace("\r\n", "\n", $chunk));
        $this->partial = array_pop($parts);

        foreach ($parts as $line) {
            $this->lines[] = $this->visibleText($line);
        }

        $this->render();
    }

    /**
     * Fold the region to the step that went well; the command says its
     * result after it.
     */
    public function finish(): void
    {
        $this->section->overwrite('<fg=green>✓</> '.$this->fit($this->status));
    }

    /**
     * Remove the region and give back everything the step wrote, for the
     * command to print before its error.
     */
    public function fail(): string
    {
        $this->section->clear();

        $lines = $this->partial === '' ? $this->lines : [...$this->lines, $this->visibleText($this->partial)];

        return $lines === [] ? '' : implode("\n", $lines)."\n";
    }

    private function render(): void
    {
        $recent = array_filter(
            [...$this->lines, $this->visibleText($this->partial)],
            fn (string $line) => trim($line) !== '',
        );

        $rows = ['<fg=yellow>›</> '.$this->fit($this->status.'…')];

        foreach (array_slice($recent, -self::VISIBLE_LINES) as $line) {
            $rows[] = '  <fg=gray>'.$this->fit($line).'</>';
        }

        $this->section->overwrite($rows);
    }

    /**
     * $text cut to fit on one row after the two-column indent, escaped so
     * that a `<none>` in Docker's output is not read as a style.
     */
    private function fit(string $text): string
    {
        return OutputFormatter::escape(mb_strimwidth($text, 0, max(10, $this->width - 3), '…'));
    }

    /**
     * What a terminal would show of $line: a carriage return redraws it from
     * the start, and colour codes take no room.
     */
    private function visibleText(string $line): string
    {
        $redrawn = strrpos($line, "\r");
        $line = $redrawn === false ? $line : substr($line, $redrawn + 1);

        return (string) preg_replace('/\e\[[0-9;?]*[A-Za-z]/', '', $line);
    }
}
