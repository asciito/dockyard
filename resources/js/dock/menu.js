/*
 * <dock:menubar-shell> and its rows (resources/views/dock/menubar-shell.blade.php).
 *
 * The menu is one Tab stop: the active row takes the focus (roving
 * tabindex), ↑ and ↓ move between rows, Home and End go to the ends, → enters
 * the actions of the row and ← goes back. Enter and Space press the native
 * button. Rows come and go with Livewire renders; when the active one goes,
 * the first row takes its place.
 *
 * Inside a Livewire component the menu reports its height to `fit(height)`,
 * so the menu bar window can follow the content.
 */
import { registerAlpineData } from './alpine';

const ITEM = '[data-dock-menu-item]';
const ACTION = '[data-dock-menu-actions] button:not([disabled])';

registerAlpineData('dockMenu', () => ({
    activeMenuItem: null,
    height: 0,
    resizeObserver: null,
    mutationObserver: null,

    init() {
        this.$nextTick(() => this.keepActiveMenuItem());

        this.mutationObserver = new MutationObserver(() => this.keepActiveMenuItem());
        this.mutationObserver.observe(this.$el, { childList: true, subtree: true });

        if (this.$el.closest('[wire\\:id]')) {
            this.resizeObserver = new ResizeObserver(() => this.reportHeight());
            this.resizeObserver.observe(this.$el);
        }
    },

    destroy() {
        this.mutationObserver?.disconnect();
        this.resizeObserver?.disconnect();
    },

    isActiveMenuItem(item) {
        return item === this.activeMenuItem;
    },

    menuItems() {
        return [...this.$el.querySelectorAll(ITEM)].filter((item) => !item.disabled && item.checkVisibility());
    },

    keepActiveMenuItem() {
        const item = this.activeMenuItem;

        if (!item || !item.isConnected || item.disabled) {
            this.activeMenuItem = this.menuItems()[0] ?? null;
        }
    },

    // A click or a Tab into the menu makes that row the active one.
    rememberMenuItem(event) {
        if (event.target.matches(ITEM)) {
            this.activeMenuItem = event.target;
        }
    },

    moveMenuFocus(event) {
        const items = this.menuItems();
        const row = event.target.closest('[data-dock-menu-row]');
        const rowItem = row?.querySelector(ITEM) ?? null;
        const actions = row ? [...row.querySelectorAll(ACTION)] : [];
        const action = actions.indexOf(event.target);
        const index = items.indexOf(rowItem);

        const target = {
            ArrowDown: () => items[(index + 1) % items.length],
            ArrowUp: () => items[(index - 1 + items.length) % items.length],
            Home: () => items[0],
            End: () => items.at(-1),
            ArrowRight: () => actions[action + 1],
            ArrowLeft: () => this.previousAction(actions, action, rowItem),
        }[event.key]?.();

        if (!target) {
            return;
        }

        event.preventDefault();

        if (target.matches(ITEM)) {
            this.activeMenuItem = target;
        }

        target.focus();
    },

    // From the first action, ← goes back to the row; from the row itself, nowhere.
    previousAction(actions, action, rowItem) {
        if (action > 0) {
            return actions[action - 1];
        }

        if (action === 0) {
            return rowItem;
        }

        return undefined;
    },

    reportHeight() {
        const height = Math.ceil(this.$el.getBoundingClientRect().height);

        if (height !== this.height) {
            this.height = height;
            this.$wire.fit(height);
        }
    },
}));
