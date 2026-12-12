<?php

namespace App\View\Highlighting;

/**
 * Phiki has no grammar for logs, so command output and container logs are
 * highlighted here: timestamps, log levels, `docker compose` progress states
 * and container prefixes. The colours are design tokens, like the ones of
 * CodeHighlighter.
 */
class LogHighlighter
{
    private const PATTERN = '/(?<timestamp>^\[\d{2}:\d{2}:\d{2}\]|\b\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:[.,]\d+)?(?:Z|[+-]\d{2}:?\d{2})?)'
        .'|(?<container>^[\w.-]+-\d+(?=\s+\|))'
        .'|(?<error>\b(?:ERROR|FATAL|D?PANIC|CRITICAL|EMERGENCY|ALERT|Error|error|crit|emerg|alert|Exception|exception|failed|Failed|FAILED|refused)\b)'
        .'|(?<warning>\b(?:WARN|WARNING|Warning|warning|warn|NOTICE|notice|deprecated|Deprecated)\b)'
        .'|(?<info>\b(?:INFO|info)\b)'
        .'|(?<debug>\b(?:DEBUG|debug|TRACE)\b)'
        .'|(?<done>\b(?:Started|Created|Running|Healthy|Built|Pulled|Recreated|Done|DONE|Captured)\b)'
        .'|(?<stopped>\b(?:Stopping|Stopped|Removing|Removed|Exited|Killed)\b)/m';

    /**
     * The colour token of each kind, and whether it is bold: log levels and
     * finished steps stand out from the surrounding text.
     *
     * @var array<string, array{token: string, bold: bool}>
     */
    private const STYLES = [
        'timestamp' => ['token' => 'muted', 'bold' => false],
        'container' => ['token' => 'info-ink', 'bold' => false],
        'error' => ['token' => 'danger-ink', 'bold' => true],
        'warning' => ['token' => 'warning-ink', 'bold' => true],
        'info' => ['token' => 'accent-ink', 'bold' => true],
        'debug' => ['token' => 'muted', 'bold' => false],
        'done' => ['token' => 'success-ink', 'bold' => true],
        'stopped' => ['token' => 'warning-ink', 'bold' => false],
    ];

    /**
     * @return string HTML, every piece of the original text escaped
     */
    public function highlight(string $log): string
    {
        $html = '';
        $offset = 0;

        preg_match_all(self::PATTERN, $log, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as $match) {
            [$text, $position] = $match[0];

            $html .= e(substr($log, $offset, $position - $offset));
            $html .= $this->span($this->kind($match), $text);
            $offset = $position + strlen($text);
        }

        return $html.e(substr($log, $offset));
    }

    private function span(string $kind, string $text): string
    {
        $style = self::STYLES[$kind];
        $weight = $style['bold'] ? '; font-weight: 600' : '';

        return '<span style="color: var(--color-'.$style['token'].')'.$weight.'">'.e($text).'</span>';
    }

    /**
     * @param  array<int|string, array{0: string, 1: int}>  $match
     */
    private function kind(array $match): string
    {
        foreach (array_keys(self::STYLES) as $kind) {
            if (($match[$kind][0] ?? '') !== '' && $match[$kind][1] !== -1) {
                return $kind;
            }
        }

        return 'debug';
    }
}
