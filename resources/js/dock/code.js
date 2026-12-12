/*
 * <dock:code> (App\View\Components\Dock\Code).
 *
 * `scrollable` is true while the block scrolls, so the block joins the Tab
 * order only then. `text()` is the code to copy, read from the block itself
 * so the page carries it once: without the line numbers, and without the
 * line break Phiki leaves after the last line, so a pasted command does not
 * run on its own. When the shown code had the home folder masked or its tabs
 * expanded, the original is in the `data-unmasked` attribute of the code, and
 * that is what is copied. It is read when copying, not kept in `x-data`, so a
 * poll that brings new text does not start the block again. A block with
 * `scrollToEnd` starts at the bottom (logs).
 */
import { registerAlpineData } from './alpine';

registerAlpineData('dockCode', ({ scrollToEnd }) => {
    // Kept out of Alpine's reactive data: a proxied observer cannot be called.
    let observer = null;

    return {
        scrollable: false,

        init() {
            const block = this.$refs.block;

            if (scrollToEnd) {
                block.scrollTop = block.scrollHeight;
            }

            observer = new ResizeObserver(() => this.measure());
            observer.observe(block);
            this.measure();
        },

        destroy() {
            observer?.disconnect();
        },

        measure() {
            const block = this.$refs.block;

            this.scrollable = block.scrollHeight > block.clientHeight || block.scrollWidth > block.clientWidth;
        },

        text() {
            const code = this.$refs.code.cloneNode(true);

            code.querySelectorAll('.line-number').forEach((number) => number.remove());

            return code.textContent.replace(/\n+$/, '');
        },

        textToCopy() {
            return this.$refs.code.dataset.unmasked ?? this.text();
        },
    };
});
