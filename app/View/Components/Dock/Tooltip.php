<?php

namespace App\View\Components\Dock;

use Closure;
use Dom\HTMLDocument;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * A short text that explains a control on hover or focus.
 *
 * The text describes the first element of the slot (`aria-describedby`).
 * When that element cannot take focus (a badge), the wrapper takes it, so
 * keyboard users reach the tooltip too. Both are decided here, on the
 * server: Livewire would drop attributes set from JavaScript on its next
 * render.
 *
 * The bubble is a manual popover, so the top layer keeps it above cards,
 * scrolling areas and open modals; resources/js/dock/tooltip.js shows,
 * places and hides it.
 */
class Tooltip extends Component
{
    public const POSITIONS = ['top', 'right', 'bottom', 'left'];

    /**
     * Elements that take focus on their own (a link only with `href`).
     */
    private const FOCUSABLE_TAGS = ['button', 'input', 'select', 'textarea', 'summary'];

    /**
     * Matches the leading whitespace and comments of the slot (Livewire adds
     * comments around @if blocks) and the opening tag of its first element.
     */
    private const FIRST_TAG = '/^((?:\s|<!--.*?-->)*)(<[a-zA-Z][\w:.-]*(?:\s+[^\s"\'>\/=]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*\s*\/?>)/s';

    public string $id;

    public string $content;

    public function __construct(
        ?string $content = null,
        public string $position = 'top',
    ) {
        $this->content = RequiredProp::of('A tooltip', 'content', $content);

        self::ensurePosition($position);

        $this->id = 'dock-tooltip-'.Str::lower(Str::random(8));
    }

    /**
     * The bubble that describes the element with `$id` in its
     * `aria-describedby`. Without an id it only repeats the accessible name
     * of its trigger (a square button's label), so screen readers skip it.
     * `$class` can hide the bubble where its trigger already shows the text
     * (a sidebar item that is not folded); a hidden bubble never opens.
     */
    public static function bubble(?string $id, string $text, string $position = 'top', string $class = ''): HtmlString
    {
        self::ensurePosition($position);

        $identity = $id === null ? 'aria-hidden="true"' : 'id="'.e($id).'" role="tooltip"';

        return new HtmlString(sprintf(
            '<span %s popover="manual" data-position="%s" x-data="dockTooltip" :style="placement" x-on:click.stop.prevent class="%s">%s</span>',
            $identity,
            e($position),
            trim('fixed inset-auto m-0 max-w-tooltip-max-width rounded-md border-0 bg-ink px-2 py-1 text-start text-caption font-normal whitespace-normal text-canvas shadow-md dark:bg-surface-raised dark:text-ink '.$class),
            e($text),
        ));
    }

    /**
     * Whether the first element of the slot takes focus without help.
     */
    public function triggerTakesFocus(string $slot): bool
    {
        $tag = $this->firstTag($slot);

        if ($tag === null) {
            return false;
        }

        $element = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$tag, LIBXML_NOERROR)->body?->firstElementChild;

        if ($element === null || $element->hasAttribute('disabled')) {
            return false;
        }

        if ($element->hasAttribute('tabindex')) {
            return $element->getAttribute('tabindex') !== '-1';
        }

        $name = strtolower($element->localName);

        if ($name === 'a') {
            return $element->hasAttribute('href');
        }

        return in_array($name, self::FOCUSABLE_TAGS, true);
    }

    /**
     * The slot with `aria-describedby` on its first element, when that
     * element takes focus; otherwise the slot as it was.
     */
    public function trigger(string $slot): string
    {
        if (! $this->triggerTakesFocus($slot)) {
            return $slot;
        }

        return preg_replace_callback(
            self::FIRST_TAG,
            fn (array $match): string => $match[1].$this->describe($match[2]),
            $slot,
            1,
        );
    }

    /**
     * Attributes of the wrapper: it takes the focus and the description when
     * the trigger cannot.
     *
     * @return array<string, string>
     */
    public function wrapperAttributes(string $slot): array
    {
        if ($this->triggerTakesFocus($slot)) {
            return [];
        }

        return ['tabindex' => '0', 'aria-describedby' => $this->id];
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <span
                {{ $attributes->merge($wrapperAttributes($slot->toHtml()))->class('inline-flex max-w-full rounded-md focus-visible:focus-ring') }}
            >{!! $trigger($slot->toHtml()) !!}{{ \App\View\Components\Dock\Tooltip::bubble($id, $content, $position) }}</span>
            BLADE;
    }

    private function firstTag(string $slot): ?string
    {
        if (preg_match(self::FIRST_TAG, $slot, $match) !== 1) {
            return null;
        }

        return $match[2];
    }

    /**
     * Adds this tooltip to the `aria-describedby` of an opening tag, keeping
     * any description it already had.
     */
    private function describe(string $tag): string
    {
        $existing = '/(\saria-describedby\s*=\s*)(["\'])(.*?)\2/s';

        if (preg_match($existing, $tag) === 1) {
            return preg_replace_callback(
                $existing,
                fn (array $match): string => $match[1].$match[2].trim($match[3].' '.$this->id).$match[2],
                $tag,
                1,
            );
        }

        return preg_replace('/^<[a-zA-Z][\w:.-]*/', '$0 aria-describedby="'.$this->id.'"', $tag, 1);
    }

    private static function ensurePosition(string $position): void
    {
        if (! in_array($position, self::POSITIONS, true)) {
            throw new InvalidArgumentException("Unknown tooltip position [{$position}]. Use top, right, bottom or left.");
        }
    }
}
