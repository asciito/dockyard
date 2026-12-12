<?php

namespace Tests\Support\Screenshots;

use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Draws the numbered marks of a documentation screenshot on the page and
 * saves the capture where the docs read it.
 *
 * A mark is a box around one element and a numbered badge; the legend of
 * each number is written in the docs, never on the image. The marks live in
 * a manual popover, so they sit in the top layer, above an open <dialog>,
 * and they let clicks through.
 *
 * A mark finds its element by CSS selector, or by its visible text or
 * accessible name:
 *
 *     ['n' => 1, 'selector' => 'nav']
 *     ['n' => 2, 'text' => __('Add project'), 'within' => '#dock-main', 'badge' => 'top-right']
 *     ['n' => 3, 'text' => 'shop.localhost', 'closest' => 'article']
 *
 * `within` narrows the search to a container, `closest` grows the box to the
 * nearest ancestor that matches, `nth` picks among several matches (from 0)
 * and `badge` places the number on a corner of the box: top-left (the
 * default), top-right, bottom-left or bottom-right. A mark whose element is
 * missing or off screen fails the capture.
 */
final class Annotator
{
    /** Where the plugin writes a screenshot named by its filename. */
    private const PLUGIN_FOLDER = 'tests/Browser/Screenshots';

    /** The colour of the marks: a magenta with 5.1:1 contrast for white digits. */
    private const COLOR = '#D6006C';

    /**
     * Wait for $page to settle and freeze it. Visit and resize in the test
     * itself, to the app's window size (the main window is 1240×800, the
     * menu bar panel 300×460), and keep the page in a variable before
     * handing it over: a page that is only a temporary value loses its
     * browser connection.
     *
     *     $page = visit($url)->resize(1240, 800);
     *     $page = Annotator::prepare($page);
     */
    public static function prepare(mixed $page): mixed
    {
        $page->assertNoJavaScriptErrors();

        return settled(self::freeze($page));
    }

    /**
     * Stop animations, transitions and the text cursor, so two captures of
     * the same screen are the same image.
     */
    public static function freeze(mixed $page): mixed
    {
        $page->script(<<<'JS'
            (() => {
                const style = document.createElement('style');
                style.textContent = `*, *::before, *::after {
                    animation-duration: 0s !important;
                    animation-delay: 0s !important;
                    animation-iteration-count: 1 !important;
                    transition: none !important;
                    caret-color: transparent !important;
                    scroll-behavior: auto !important;
                }`;
                document.head.appendChild(style);
                document.activeElement?.blur?.();
            })()
            JS);

        return $page;
    }

    /**
     * Bring the element $selector to the top of its scrolling container.
     */
    public static function scrollTo(mixed $page, string $selector): mixed
    {
        $page->script('document.querySelector('.json_encode($selector).')?.scrollIntoView({block: "start"})');

        return $page;
    }

    /**
     * Draw $marks on the page.
     *
     * @param  list<array{n: int, selector?: string, text?: string, within?: string, closest?: string, nth?: int, badge?: string}>  $marks
     */
    public static function annotate(mixed $page, array $marks): mixed
    {
        $marks = json_encode($marks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $color = self::COLOR;

        $page->script(<<<JS
            (() => {
                const marks = {$marks};
                const color = '{$color}';
                const pad = 4;
                const size = 24;

                document.getElementById('doc-annotations')?.remove();

                const host = document.createElement('div');
                host.id = 'doc-annotations';
                host.setAttribute('popover', 'manual');
                host.style.cssText = 'position:fixed;inset:0;width:100vw;height:100vh;margin:0;padding:0;border:0;'
                    + 'background:transparent;overflow:visible;pointer-events:none;';
                document.body.appendChild(host);
                host.showPopover();

                const visible = (element) => {
                    const rect = element.getBoundingClientRect();

                    return rect.width > 0 && rect.height > 0 && getComputedStyle(element).visibility !== 'hidden';
                };

                const named = (element, text) => {
                    const own = (element.innerText ?? element.textContent ?? '').trim().replace(/\\s+/g, ' ');

                    return own === text || element.getAttribute('aria-label') === text || element.getAttribute('title') === text;
                };

                const find = (mark) => {
                    const scope = mark.within ? document.querySelector(mark.within) : document;

                    if (! scope) {
                        throw new Error('Mark ' + mark.n + ': no container ' + mark.within);
                    }

                    let found = mark.selector
                        ? [...scope.querySelectorAll(mark.selector)]
                        : [...scope.querySelectorAll('*')].filter((element) => named(element, mark.text));

                    found = found.filter(visible);

                    if (mark.text) {
                        // The innermost element with that text, then its control.
                        found = found.filter((element) => ! found.some((other) => other !== element && element.contains(other)));
                        found = found.map((element) => element.closest('button, a, label, [role="tab"], [role="switch"], input, select') ?? element);
                    }

                    let element = found[mark.nth ?? 0];

                    if (! element) {
                        throw new Error('Mark ' + mark.n + ': nothing matches ' + (mark.selector ?? JSON.stringify(mark.text)));
                    }

                    if (mark.closest) {
                        element = element.closest(mark.closest) ?? element;
                    }

                    return element;
                };

                for (const mark of marks) {
                    const rect = find(mark).getBoundingClientRect();
                    const left = Math.max(2, rect.left - pad);
                    const top = Math.max(2, rect.top - pad);
                    const right = Math.min(innerWidth - 2, rect.right + pad);
                    const bottom = Math.min(innerHeight - 2, rect.bottom + pad);

                    if (rect.bottom < 0 || rect.top > innerHeight || rect.right < 0 || rect.left > innerWidth) {
                        throw new Error('Mark ' + mark.n + ' is off screen');
                    }

                    const box = document.createElement('div');
                    box.style.cssText = 'position:fixed;box-sizing:border-box;border-radius:8px;'
                        + 'border:2px solid ' + color + ';box-shadow:0 0 0 2px #fff, inset 0 0 0 1px #fff;'
                        + 'left:' + left + 'px;top:' + top + 'px;width:' + (right - left) + 'px;height:' + (bottom - top) + 'px;';
                    host.appendChild(box);

                    const corner = mark.badge ?? 'top-left';
                    let x = corner.endsWith('right') ? right : left;
                    let y = corner.startsWith('bottom') ? bottom : top;
                    x = Math.min(Math.max(x, size / 2 + 2), innerWidth - size / 2 - 2);
                    y = Math.min(Math.max(y, size / 2 + 2), innerHeight - size / 2 - 2);

                    const badge = document.createElement('div');
                    badge.textContent = String(mark.n);
                    badge.style.cssText = 'position:fixed;box-sizing:border-box;display:flex;align-items:center;justify-content:center;'
                        + 'width:' + size + 'px;height:' + size + 'px;border-radius:9999px;background:' + color + ';color:#fff;'
                        + 'font:700 13px/1 -apple-system, BlinkMacSystemFont, "Inter", sans-serif;'
                        + 'border:2px solid #fff;box-shadow:0 1px 3px rgba(0,0,0,.35);'
                        + 'left:' + (x - size / 2) + 'px;top:' + (y - size / 2) + 'px;';
                    host.appendChild(badge);
                }
            })()
            JS);

        return $page;
    }

    /**
     * Save the visible window as docs/imagenes/<name>.png (Spanish) or
     * docs/en/images/<name>.png (English).
     */
    public static function save(mixed $page, string $name, string $locale): void
    {
        $capture = "docs-{$locale}-{$name}";
        $page->screenshot(fullPage: false, filename: $capture);

        $from = base_path(self::PLUGIN_FOLDER."/{$capture}.png");

        if (! is_file($from)) {
            throw new RuntimeException("The screenshot {$capture} was not written to ".self::PLUGIN_FOLDER.'.');
        }

        $folder = base_path($locale === 'es' ? 'docs/imagenes' : 'docs/en/images');
        File::ensureDirectoryExists($folder);
        File::move($from, "{$folder}/{$name}.png");
    }
}
