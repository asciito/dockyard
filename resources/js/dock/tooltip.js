/*
 * The bubble of <dock:tooltip> and of square buttons
 * (App\View\Components\Dock\Tooltip::bubble).
 *
 * It belongs to its parent, the trigger. It appears after 500 ms of hover
 * or at once with keyboard focus, and goes away when both end or with
 * Escape. Moving the pointer onto the bubble keeps it: the bubble is inside
 * the trigger, and a short grace covers the gap between them (WCAG 1.4.13).
 * Only an open bubble listens to the document and the window.
 */
import { registerAlpineData } from './alpine';

const HOVER_DELAY = 500;
const HIDE_GRACE = 100;
const GAP = 4;
const OPPOSITE = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' };

registerAlpineData('dockTooltip', () => ({
    placement: {},
    hovering: false,
    focused: false,
    showTimer: null,
    hideTimer: null,
    listeners: [],
    openListeners: [],

    init() {
        const trigger = this.$el.parentElement;

        this.listen(trigger, 'mouseenter', () => {
            this.hovering = true;
            this.schedule(HOVER_DELAY);
        });
        this.listen(trigger, 'mouseleave', () => {
            this.hovering = false;
            this.scheduleHide();
        });
        this.listen(trigger, 'focusin', (event) => {
            if (event.target.matches(':focus-visible')) {
                this.focused = true;
                this.schedule(0);
            }
        });
        this.listen(trigger, 'focusout', () => {
            this.focused = false;
            this.scheduleHide();
        });
        this.listen(trigger, 'pointerdown', () => this.hide());
    },

    destroy() {
        clearTimeout(this.showTimer);
        clearTimeout(this.hideTimer);
        release(this.listeners);
        release(this.openListeners);
    },

    listen(target, type, handler, capture = false, listeners = this.listeners) {
        target.addEventListener(type, handler, capture);
        listeners.push([target, type, handler, capture]);
    },

    listenWhileOpen() {
        if (this.openListeners.length > 0) {
            return;
        }

        this.listen(document, 'keydown', (event) => this.dismiss(event), true, this.openListeners);
        this.listen(window, 'scroll', () => this.place(), true, this.openListeners);
        this.listen(window, 'resize', () => this.place(), false, this.openListeners);
    },

    isOpen() {
        return this.$el.matches(':popover-open');
    },

    schedule(delay) {
        clearTimeout(this.hideTimer);
        clearTimeout(this.showTimer);
        this.showTimer = setTimeout(() => this.show(), delay);
    },

    scheduleHide() {
        clearTimeout(this.showTimer);
        clearTimeout(this.hideTimer);
        this.hideTimer = setTimeout(() => {
            if (!this.hovering && !this.focused) {
                this.hide();
            }
        }, HIDE_GRACE);
    },

    show() {
        if (!this.$el.isConnected) {
            return;
        }

        if (!this.isOpen()) {
            this.$el.showPopover();
        }

        // Its classes hide it here (a sidebar item that shows its text): it stays closed,
        // so it does not take the Escape key from what is around it.
        if (getComputedStyle(this.$el).display === 'none') {
            this.$el.hidePopover();

            return;
        }

        this.listenWhileOpen();
        this.place();
    },

    hide() {
        clearTimeout(this.showTimer);

        if (this.isOpen()) {
            this.$el.hidePopover();
        }

        release(this.openListeners);
    },

    /* Escape closes the tooltip first; a second Escape reaches the modal around it. */
    dismiss(event) {
        if (event.key !== 'Escape' || !this.isOpen()) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        this.hovering = false;
        this.focused = false;
        this.hide();
    },

    /* Places the bubble on its side of the trigger, or on the opposite one when it does not fit. */
    place() {
        if (!this.isOpen()) {
            return;
        }

        const trigger = this.$el.parentElement.getBoundingClientRect();
        const bubble = this.$el.getBoundingClientRect();
        const fits = {
            top: trigger.top - bubble.height - GAP >= 0,
            bottom: trigger.bottom + bubble.height + GAP <= window.innerHeight,
            left: trigger.left - bubble.width - GAP >= 0,
            right: trigger.right + bubble.width + GAP <= window.innerWidth,
        };

        let side = this.$el.dataset.position;

        if (!fits[side] && fits[OPPOSITE[side]]) {
            side = OPPOSITE[side];
        }

        let top;
        let left;

        if (side === 'top' || side === 'bottom') {
            left = trigger.left + trigger.width / 2 - bubble.width / 2;
            top = side === 'top' ? trigger.top - bubble.height - GAP : trigger.bottom + GAP;
        } else {
            top = trigger.top + trigger.height / 2 - bubble.height / 2;
            left = side === 'left' ? trigger.left - bubble.width - GAP : trigger.right + GAP;
        }

        this.placement = {
            top: `${clamp(top, GAP, window.innerHeight - bubble.height - GAP)}px`,
            left: `${clamp(left, GAP, window.innerWidth - bubble.width - GAP)}px`,
        };
    },
}));

function release(listeners) {
    for (const [target, type, handler, capture] of listeners) {
        target.removeEventListener(type, handler, capture);
    }

    listeners.length = 0;
}

function clamp(value, min, max) {
    return Math.min(Math.max(value, min), Math.max(min, max));
}
