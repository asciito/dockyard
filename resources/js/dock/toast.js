/*
 * <dock:toast> (resources/views/dock/toast.blade.php), fed by App\View\Toast.
 *
 * At most three toasts stack; the oldest goes first. Each one closes after
 * its duration (0 keeps it), and every timer pauses while the pointer or the
 * focus is on the stack (WCAG 2.2.1). The text goes to a live region so it
 * is announced; the toast itself never takes the focus.
 *
 * A toast with a `key` is shown once while it stays: another with the same
 * key replaces it in its place, so a failure that repeats (a poll) does not
 * stack; the same message is not announced again. The `dock-toast-dismiss`
 * event closes the toast of a key.
 */
import { registerAlpineData } from './alpine';

const EVENT = 'dock-toast';
const DISMISS_EVENT = 'dock-toast-dismiss';
const LIMIT = 3;
const LEAVE_DURATION = 120;

registerAlpineData('dockToasts', () => ({
    toasts: [],
    announcements: { polite: '', assertive: '' },
    paused: false,
    nextId: 1,
    stopListening: null,
    stopDismissing: null,
    keepShown: null,

    init() {
        this.stopListening = window.Livewire.on(EVENT, (toast) => this.add(toast));
        this.stopDismissing = window.Livewire.on(DISMISS_EVENT, ({ key }) => this.dismissKey(key));

        // The live regions are only heard while the stack is shown, so it is
        // shown from the start; wire:navigate moves it, which hides it.
        this.keepShown = () => this.show();
        document.addEventListener('livewire:navigated', this.keepShown);
        this.show();
    },

    destroy() {
        this.stopListening?.();
        this.stopDismissing?.();
        document.removeEventListener('livewire:navigated', this.keepShown);

        for (const toast of this.toasts) {
            clearTimeout(toast.timer);
            clearTimeout(toast.leaveTimer);
        }
    },

    show() {
        if (this.$el.isConnected && !this.$el.matches(':popover-open')) {
            this.$el.showPopover();
        }
    },

    add({ variant = 'success', heading = null, text = '', duration = 5000, key = null }) {
        const current = key === null ? undefined : this.toasts.find((item) => item.key === key && item.visible);

        if (current !== undefined) {
            this.replace(current, { variant, heading, text, duration });

            return;
        }

        const toast = {
            id: this.nextId++,
            key,
            variant,
            heading,
            text,
            visible: false,
            remaining: duration,
            startedAt: null,
            timer: null,
            leaveTimer: null,
        };

        const older = this.toasts.filter((item) => item.visible);
        const excess = older.length - (LIMIT - 1);

        older.slice(0, Math.max(excess, 0)).forEach((old) => this.dismiss(old.id));
        this.toasts.push(toast);

        this.bringToFront();
        this.announce(toast);
        this.$nextTick(() => {
            const shown = this.find(toast.id);

            if (shown === undefined) {
                return;
            }

            shown.visible = true;

            if (!this.paused) {
                this.start(shown);
            }
        });
    },

    replace(toast, { variant, heading, text, duration }) {
        const repeated = toast.variant === variant && toast.heading === heading && toast.text === text;

        clearTimeout(toast.timer);
        Object.assign(toast, { variant, heading, text, remaining: duration, startedAt: null, timer: null });

        this.bringToFront();

        if (!repeated) {
            this.announce(toast);
        }

        if (!this.paused) {
            this.start(toast);
        }
    },

    find(id) {
        return this.toasts.find((toast) => toast.id === id);
    },

    /* Showing the popover again puts the stack above a modal opened after it. */
    bringToFront() {
        if (this.$el.matches(':popover-open')) {
            this.$el.hidePopover();
        }

        this.$el.showPopover();
    },

    announce(toast) {
        const channel = toast.variant === 'danger' ? 'assertive' : 'polite';
        const message = [toast.heading, toast.text].filter(Boolean).join('. ');

        // Emptying the region first makes a repeated message be announced again.
        this.announcements[channel] = '';
        this.$nextTick(() => {
            this.announcements[channel] = message;
        });
    },

    start(toast) {
        if (toast === undefined || !toast.visible || toast.timer !== null || toast.remaining <= 0) {
            return;
        }

        toast.startedAt = Date.now();
        toast.timer = setTimeout(() => this.dismiss(toast.id), toast.remaining);
    },

    pause() {
        this.paused = true;

        for (const toast of this.toasts) {
            if (toast.timer === null) {
                continue;
            }

            clearTimeout(toast.timer);
            toast.timer = null;
            toast.remaining -= Date.now() - toast.startedAt;
        }
    },

    resume(event = null) {
        // Focus moving between two toasts does not leave the stack.
        if (event?.relatedTarget instanceof Node && this.$el.contains(event.relatedTarget)) {
            return;
        }

        if (this.$el.matches(':hover') || this.$el.contains(document.activeElement)) {
            return;
        }

        this.paused = false;
        this.toasts.forEach((toast) => this.start(toast));
    },

    dismissKey(key) {
        this.toasts.filter((toast) => toast.key === key).forEach((toast) => this.dismiss(toast.id));
    },

    dismiss(id) {
        const toast = this.find(id);

        if (toast === undefined || !toast.visible) {
            return;
        }

        clearTimeout(toast.timer);
        toast.timer = null;
        toast.visible = false;

        toast.leaveTimer = setTimeout(() => {
            this.toasts = this.toasts.filter((item) => item.id !== id);
        }, LEAVE_DURATION);
    },
}));
