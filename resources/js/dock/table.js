/*
 * <dock:table> (resources/views/dock/table.blade.php).
 *
 * A table wider than its container scrolls inside a wrapper. While it does,
 * the wrapper becomes a named region in the Tab order, so the keyboard can
 * scroll it; a table that fits adds no stop to the Tab order.
 */
import { registerAlpineData } from './alpine';

registerAlpineData('dockTableScroll', () => {
    // Kept out of Alpine's reactive data: a proxied observer cannot be called.
    let observer = null;

    return {
        scrolls: false,

        init() {
            const wrapper = this.$el;
            const update = () => {
                this.scrolls = wrapper.scrollWidth > wrapper.clientWidth;
            };

            observer = new ResizeObserver(update);
            observer.observe(wrapper);

            if (wrapper.firstElementChild !== null) {
                observer.observe(wrapper.firstElementChild);
            }

            update();
        },

        destroy() {
            observer?.disconnect();
        },
    };
});
