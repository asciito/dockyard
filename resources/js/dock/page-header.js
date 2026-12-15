/*
 * A sticky <dock:page-header> (resources/views/dock/page-header.blade.php).
 *
 * `stuck` is true once the page has scrolled and the header holds at the top
 * of the window (its sticky `top`), so it gets its background, border and
 * shadow only then.
 */
import { registerAlpineData } from './alpine';

registerAlpineData('dockPageHeader', () => ({
    stuck: false,
    update: null,

    init() {
        this.update = () => {
            const top = parseFloat(window.getComputedStyle(this.$el).top) || 0;

            this.stuck = window.scrollY > 0 && Math.round(this.$el.getBoundingClientRect().top) <= top;
        };

        this.update();
        window.addEventListener('scroll', this.update, { passive: true });
        window.addEventListener('resize', this.update);
    },

    destroy() {
        window.removeEventListener('scroll', this.update);
        window.removeEventListener('resize', this.update);
    },
}));
