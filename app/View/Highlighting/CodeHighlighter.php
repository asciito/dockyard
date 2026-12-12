<?php

namespace App\View\Highlighting;

use Phiki\Phiki;
use Phiki\Theme\Theme;
use Throwable;

/**
 * Highlights code blocks for the UI, always on this machine: code can carry
 * passwords (an add-on's .env, a user's Caddy directives), so it never
 * leaves it. Phiki handles the languages it has a grammar for; logs and
 * .env blocks have their own small highlighters.
 *
 * Every colour is a design token (`var(--color-…)`), so one theme follows
 * the light and the dark appearance. Each token reaches 4.5:1 on the code
 * block's background in both.
 */
class CodeHighlighter
{
    /**
     * The Phiki grammar of each language. Phiki has no Caddyfile grammar;
     * nginx has the same shape of directives and blocks.
     */
    private const GRAMMARS = [
        'yaml' => 'yaml',
        'caddyfile' => 'nginx',
        'shell' => 'shellscript',
    ];

    private const THEME = 'dockyard';

    public function __construct(private readonly LogHighlighter $logs) {}

    /**
     * @return array{html: string, numbered: bool} HTML for inside a <code>, every piece of the code escaped
     */
    public function highlight(string $code, ?string $language): array
    {
        if ($language === 'log') {
            return ['html' => $this->logs->highlight($code), 'numbered' => false];
        }

        if ($language === 'dotenv') {
            return ['html' => $this->dotenv($code), 'numbered' => false];
        }

        if ($language === null || ! array_key_exists($language, self::GRAMMARS)) {
            return ['html' => e($code), 'numbered' => false];
        }

        try {
            $html = $this->phiki($code, self::GRAMMARS[$language]);
        } catch (Throwable $e) {
            // A grammar that chokes on some input must not break the page.
            report($e);

            return ['html' => e($code), 'numbered' => false];
        }

        return ['html' => $html, 'numbered' => true];
    }

    /**
     * Phiki renders a whole <pre><code> block; the code component has its own,
     * so only what goes inside <code> is kept.
     */
    private function phiki(string $code, string $grammar): string
    {
        // A trailing line break would show as one more numbered, empty line.
        $code = rtrim($code, "\r\n");

        $html = (new Phiki)
            ->theme(self::THEME, Theme::parse($this->theme()))
            ->codeToHtml($code, $grammar, self::THEME)
            ->withGutter()
            ->toString();

        if (preg_match('#^<pre\b[^>]*><code\b[^>]*>(.*)</code></pre>$#s', $html, $matches) !== 1) {
            return e($code);
        }

        return $matches[1];
    }

    /**
     * A TextMate theme with design tokens for colours.
     *
     * @return array{name: string, colors: array<string, string>, tokenColors: list<array{scope: list<string>, settings: array{foreground: string}}>}
     */
    private function theme(): array
    {
        return [
            'name' => self::THEME,
            'colors' => [
                'editor.foreground' => $this->token('ink'),
                'editorLineNumber.foreground' => $this->token('muted'),
            ],
            'tokenColors' => [
                [
                    'scope' => ['comment', 'punctuation', 'meta.brace', 'keyword.operator'],
                    'settings' => ['foreground' => $this->token('muted')],
                ],
                [
                    // YAML keys, Caddyfile directives and shell commands.
                    'scope' => ['entity.name.tag', 'keyword', 'storage', 'support.function', 'entity.name.function', 'support.type.property-name'],
                    'settings' => ['foreground' => $this->token('accent-ink')],
                ],
                [
                    'scope' => ['string'],
                    'settings' => ['foreground' => $this->token('success-ink')],
                ],
                [
                    // Numbers, booleans, null and shell flags.
                    'scope' => ['constant'],
                    'settings' => ['foreground' => $this->token('warning-ink')],
                ],
                [
                    'scope' => ['variable', 'constant.character.escape', 'entity.name.type.anchor', 'variable.other.alias'],
                    'settings' => ['foreground' => $this->token('info-ink')],
                ],
                [
                    'scope' => ['invalid'],
                    'settings' => ['foreground' => $this->token('danger-ink')],
                ],
            ],
        ];
    }

    private function dotenv(string $code): string
    {
        $lines = array_map(function (string $line): string {
            if (str_starts_with(ltrim($line), '#')) {
                return $this->span('muted', $line);
            }

            if (! str_contains($line, '=')) {
                return e($line);
            }

            [$key, $value] = explode('=', $line, 2);

            return $this->span('accent-ink', $key).$this->span('muted', '=').$this->span('success-ink', $value);
        }, explode("\n", $code));

        return implode("\n", $lines);
    }

    private function span(string $token, string $text): string
    {
        return '<span style="color: '.$this->token($token).'">'.e($text).'</span>';
    }

    private function token(string $name): string
    {
        return "var(--color-{$name})";
    }
}
