<?php

namespace App\View\Components\Dock;

use App\View\Highlighting\CodeHighlighter;
use App\View\PathMask;
use Closure;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * A block of code or of a log, with a top bar that names it and a copy
 * button. The displayed code has the home folder masked as `~` before it is
 * highlighted; copying takes the original text, without line numbers. The
 * copy is read from the block itself, so the page carries the code once:
 * only when masking changed it does the original go along too, in a data
 * attribute: `x-data` stays the same when a poll brings new text, so the
 * block keeps its scroll and its copy state. Bytes that are not UTF-8 are
 * replaced before anything else, so the copy matches what is shown. The
 * browser side is resources/js/dock/code.js.
 *
 * Highlighted code takes its colours from the design tokens, so it follows
 * the appearance; YAML, Caddyfile and shell blocks number their lines. Tabs
 * are shown as spaces: a tab stop counts from the start of the line, line
 * number included, so a leading tab would indent less than the ones after
 * it. Copying keeps the tabs. A log
 * is in English, and says so to screen readers (`lang="en"`). The `tools`
 * slot puts more controls in the top bar, before the copy button (live-log).
 */
class Code extends Component
{
    private const LANGUAGES = ['yaml', 'dotenv', 'caddyfile', 'log', 'shell', 'text'];

    /** The columns a tab takes on screen. */
    private const TAB_WIDTH = 4;

    /**
     * Height limits before the block scrolls, on the 4 px scale.
     */
    private const MAX_HEIGHTS = [
        'sm' => 'max-h-64',
        'md' => 'max-h-80',
        'lg' => 'max-h-120',
    ];

    /** @var array{html: string, numbered: bool} */
    public array $highlighted;

    /** The code to copy when it differs from the one shown (the home folder was masked or tabs expanded), else null. */
    public ?string $unmasked;

    public string $code;

    public function __construct(
        ?string $code = null,
        public string $language = 'text',
        public ?string $label = null,
        public bool $copy = true,
        public ?string $maxHeight = null,
        public bool $scrollToEnd = false,
    ) {
        $this->code = $code = RequiredProp::of('A code block', 'code', $code);

        if (! in_array($language, self::LANGUAGES, true)) {
            throw new InvalidArgumentException(
                "Unknown code language [{$language}]. Use yaml, dotenv, caddyfile, log, shell or text."
            );
        }

        if ($maxHeight !== null && ! array_key_exists($maxHeight, self::MAX_HEIGHTS)) {
            throw new InvalidArgumentException("Unknown code max height [{$maxHeight}]. Use sm, md or lg.");
        }

        $this->label ??= self::defaultLabel($language);
        $code = mb_scrub($code, 'UTF-8');

        // The home folder is masked and tabs expanded before highlighting; copying still takes the original.
        $shown = self::expandTabs(PathMask::mask($code));
        $highlighterLanguage = $language === 'text' ? null : $language;
        $this->highlighted = app(CodeHighlighter::class)->highlight($shown, $highlighterLanguage);
        $this->unmasked = $shown === $code ? null : $code;
    }

    /**
     * $code with every tab replaced by the spaces up to the next tab stop.
     */
    private static function expandTabs(string $code): string
    {
        if (! str_contains($code, "\t")) {
            return $code;
        }

        return implode("\n", array_map(function (string $line): string {
            $expanded = '';

            foreach (mb_str_split($line) as $character) {
                $expanded .= $character === "\t"
                    ? str_repeat(' ', self::TAB_WIDTH - mb_strlen($expanded) % self::TAB_WIDTH)
                    : $character;
            }

            return $expanded;
        }, explode("\n", $code)));
    }

    /**
     * The name of a block in $language when none is given: the format, or
     * what the block holds.
     */
    private static function defaultLabel(string $language): string
    {
        return match ($language) {
            'yaml' => 'YAML',
            'dotenv' => '.env',
            'caddyfile' => 'Caddyfile',
            'log' => __('Log'),
            'shell' => 'Shell',
            default => __('Text'),
        };
    }

    public function heightClass(): string
    {
        return $this->maxHeight === null ? '' : self::MAX_HEIGHTS[$this->maxHeight];
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <div
                {{ $attributes->class('overflow-hidden rounded-lg border border-subtle bg-surface-sunken') }}
                x-data="dockCode({ scrollToEnd: @js($scrollToEnd) })"
            >
                <div class="flex items-center justify-between gap-3 border-b border-subtle py-1 ps-4 pe-1.5">
                    <span class="font-mono text-micro tracking-wide text-muted uppercase">{{ $label }}</span>
                    <span class="flex items-center gap-1">
                    @isset($tools)
                        {{ $tools }}
                    @endisset
                    @if ($copy)
                        <span class="flex items-center" x-data="dockCopy">
                            <span class="sr-only" aria-live="polite" x-text="copied ? {{ \Illuminate\Support\Js::from(__('Copied')) }} : ''"></span>
                            <dock:button size="xs" variant="ghost" x-on:click="copy(textToCopy())">
                                <dock:icon name="clipboard-document" x-show="!copied" />
                                <dock:icon name="check" x-show="copied" x-cloak />
                                <span x-text="copied ? {{ \Illuminate\Support\Js::from(__('Copied')) }} : {{ \Illuminate\Support\Js::from(__('Copy')) }}">{{ __('Copy') }}</span>
                            </dock:button>
                        </span>
                    @endif
                    </span>
                </div>
                <pre
                    x-ref="block"
                    role="region"
                    aria-label="{{ $label }}"
                    x-bind:tabindex="scrollable ? 0 : null"
                    class="scrollbar-thin {{ $heightClass() }} overflow-auto font-mono text-code text-ink focus-visible:focus-ring-inset"
                ><code x-ref="code" @if ($language === 'log') lang="en" @endif @if ($unmasked !== null) data-unmasked="{{ $unmasked }}" @endif @class(['block min-w-max px-4 py-4', 'dock-code-numbered' => $highlighted['numbered']])>{!! $highlighted['html'] !!}</code></pre>
            </div>
            BLADE;
    }
}
