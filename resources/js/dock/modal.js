/*
 * <dock:modal> (resources/views/dock/modal.blade.php).
 *
 * `isOpen` is bound to the view's wire:model or x-model through x-modelable.
 * Its name is unusual on purpose: x-model reads its expression inside the
 * modal's own scope, so a view variable named like it would bind to itself.
 * Opening uses showModal(): the browser traps focus and makes the page
 * inert. Focus goes to the element marked autofocus, else to the first
 * control, else to the title; on closing it returns to what opened the
 * modal. Escape and a click on the backdrop close a dismissible modal.
 */
import { registerAlpineData } from './alpine';

const FOCUSABLE = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(', ');

registerAlpineData('dockModal', ({ dismissible }) => ({
    isOpen: false,
    opener: null,
    pressedOnBackdrop: false,

    init() {
        const dialog = this.$el;

        this.$watch('isOpen', (open) => this.sync(open));
        this.$nextTick(() => this.sync(this.isOpen));

        dialog.addEventListener('close', () => {
            this.isOpen = false;
            this.restoreFocus();
        });

        // A modal that cannot be dismissed ignores Escape. Stopping the key
        // itself is needed: browsers may close the dialog after a cancelled
        // `cancel` event when the user presses Escape twice.
        dialog.addEventListener('keydown', (event) => {
            if (!dismissible && event.key === 'Escape') {
                event.preventDefault();
            }
        });
        dialog.addEventListener('cancel', (event) => {
            if (!dismissible) {
                event.preventDefault();
            }
        });

        // A click on the backdrop reaches the dialog itself: its content
        // fills it edge to edge. A press that started inside (selecting text)
        // and ended outside is not a click on the backdrop.
        dialog.addEventListener('pointerdown', (event) => {
            this.pressedOnBackdrop = event.target === dialog;
        });
        dialog.addEventListener('click', (event) => {
            if (dismissible && this.pressedOnBackdrop && event.target === dialog) {
                this.close();
            }
        });
    },

    close() {
        this.isOpen = false;
    },

    sync(open) {
        const dialog = this.$el;

        if (open && !dialog.open) {
            this.opener = document.activeElement;
            dialog.showModal();
            this.focusFirst();
        }

        if (!open && dialog.open) {
            dialog.close();
        }
    },

    focusFirst() {
        const dialog = this.$el;
        const marked = dialog.querySelector('[autofocus]');
        const control = [...dialog.querySelectorAll(FOCUSABLE)].find(
            (element) => !element.closest('[data-dock-modal-close]') && element.checkVisibility(),
        );
        const title = dialog.querySelector('[data-dock-modal-title]');

        (marked ?? control ?? title ?? dialog)?.focus();
    },

    restoreFocus() {
        if (this.opener instanceof HTMLElement && this.opener.isConnected) {
            this.opener.focus();
        }

        this.opener = null;
    },
}));
